<?php

namespace App\Http\Controllers;

use App\Enums\ActivityType;
use App\Enums\DiagnosisSubmission;
use App\Enums\Role;
use App\Enums\ServiceStatus;
use App\Http\Requests\Services\AssignTechnicianRequest;
use App\Http\Requests\Services\StoreServiceIntakeRequest;
use App\Models\Diagnosis;
use App\Models\Service;
use App\Models\ServiceActivity;
use App\Models\User;
use App\Services\FinancialSummary;
use App\Services\ServiceIntakeService;
use App\Services\ServiceListQuery;
use App\Services\ServiceStatusService;
use App\Services\TicketAssignmentService;
use App\Support\BackUrl;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

class ServiceController extends Controller
{
    public function index(Request $request, ServiceListQuery $listQuery): View
    {
        /** @var User $actor */
        $actor = $request->user();

        $filters = $listQuery->parseFilters($actor, $request->query());
        $services = $listQuery->paginate($actor, $request->query());

        $isOffice = $actor->isOffice();
        $summaries = $isOffice
            ? FinancialSummary::forServices($services->getCollection())
            : [];

        $technicians = User::query()
            ->activeTechnicians()
            ->get(['id', 'name', 'username', 'role']);

        $queryString = $request->getQueryString();
        $currentListUrl = '/services'.($queryString ? '?'.$queryString : '');

        return view('services.index', [
            'services' => $services,
            'summaries' => $summaries,
            'filters' => $filters,
            'technicians' => $technicians,
            'statusOptions' => ServiceListQuery::STATUS_OPTIONS,
            'paymentStatusOptions' => ServiceListQuery::PAYMENT_STATUS_OPTIONS,
            'isOffice' => $isOffice,
            'isAdminService' => $actor->role === Role::ADMIN_SERVICE,
            'currentListUrl' => $currentListUrl,
            'deviceTypes' => ServiceIntakeService::DEVICE_TYPES,
            'serviceTypes' => ServiceIntakeService::SERVICE_TYPES,
            'claimServiceType' => Service::TYPE_WARRANTY_CLAIM,
        ]);
    }

    public function create(): View
    {
        $technicians = User::query()
            ->activeTechnicians()
            ->get(['id', 'name', 'username', 'role']);

        return view('services.create', [
            'technicians' => $technicians,
            'deviceTypes' => ServiceIntakeService::DEVICE_TYPES,
            'serviceTypes' => ServiceIntakeService::SERVICE_TYPES,
            'claimServiceType' => Service::TYPE_WARRANTY_CLAIM,
        ]);
    }

    public function store(
        StoreServiceIntakeRequest $request,
        ServiceIntakeService $intakeService,
    ): RedirectResponse {
        /** @var User $actor */
        $actor = $request->user();

        $service = $intakeService->create(
            $actor,
            $request->validatedPayload(),
            $request->photoFiles(),
        );

        return redirect()
            ->route('services.show', $service)
            ->with('status', 'Tiket servis berhasil dibuat.');
    }

    public function show(Request $request, Service $service): View
    {
        /** @var User $actor */
        $actor = $request->user();
        Gate::authorize('view', $service);

        $service->load([
            'customer',
            'device',
            'technician',
            'creator',
            'items',
            'payments',
            'diagnoses' => fn ($query) => $query
                ->orderBy('created_at')
                ->orderBy('id'),
            'statusHistory' => fn ($query) => $query
                ->with('changer')
                ->orderBy('created_at')
                ->orderBy('id'),
            'activities' => fn ($query) => $query
                ->with([
                    'creator',
                    'photos' => fn ($photoQuery) => $photoQuery->orderBy('id'),
                ])
                ->orderBy('created_at')
                ->orderBy('id'),
        ]);

        $financialSummary = FinancialSummary::forService($service);
        $backUrl = BackUrl::sanitize(is_scalar($request->query('back')) ? (string) $request->query('back') : null);

        $isOffice = $actor->isOffice();
        $isTechnician = $actor->isTechnician();
        $isAssignedTechnician = $isTechnician && $service->technician_id === $actor->id;
        $isTerminalService = ServiceStatusService::isTerminal($service->status);
        $isDoneForTechnician = $isAssignedTechnician && $service->status === ServiceStatus::SELESAI;
        $canTechnicianAddDiagnosis = $isAssignedTechnician && ! $isTerminalService;
        $diagnoses = $service->diagnoses;
        $latestDiagnosis = $diagnoses->last();
        $hasReviewedDiagnosis = $diagnoses->contains(
            static fn (Diagnosis $row): bool => $row->submission_status === DiagnosisSubmission::REVIEWED,
        );

        $editingDiagnosis = null;
        if ($canTechnicianAddDiagnosis) {
            $requestedEditId = $request->query('edit_diagnosis');
            if (is_scalar($requestedEditId) && ctype_digit((string) $requestedEditId)) {
                $candidate = $diagnoses->firstWhere('id', (int) $requestedEditId);
                if (
                    $candidate instanceof Diagnosis
                    && $candidate->technician_id === $actor->id
                    && $candidate->submission_status === DiagnosisSubmission::DRAFT
                ) {
                    $editingDiagnosis = $candidate;
                }
            }

            if ($editingDiagnosis === null && $request->old('_diagnosis_form') === 'edit') {
                $oldEditId = $request->old('_diagnosis_id');
                if (is_scalar($oldEditId) && ctype_digit((string) $oldEditId)) {
                    $candidate = $diagnoses->firstWhere('id', (int) $oldEditId);
                    if (
                        $candidate instanceof Diagnosis
                        && $candidate->technician_id === $actor->id
                        && $candidate->submission_status === DiagnosisSubmission::DRAFT
                    ) {
                        $editingDiagnosis = $candidate;
                    }
                }
            }
        }

        $openDiagnosisForm = $canTechnicianAddDiagnosis && (
            $editingDiagnosis !== null
            || $request->boolean('add_diagnosis')
            || in_array($request->old('_diagnosis_form'), ['create', 'edit'], true)
        );

        $isTicketOwner = $service->created_by === $actor->id;
        $canOperate = $actor->can('operate', $service);
        $canTransfer = $actor->can('transfer', $service);
        $isReadOnlyAdmin = $actor->role === Role::ADMIN_SERVICE && ! $isTicketOwner;
        $isContinuingForOwner = $actor->role === Role::KEPALA_TOKO
            && ! $isTicketOwner
            && $service->creator?->role === Role::ADMIN_SERVICE;
        $isClaimTicket = $service->service_type === Service::TYPE_WARRANTY_CLAIM;

        $workActivities = $service->activities
            ->filter(static fn (ServiceActivity $activity): bool => $activity->activity_type === ActivityType::WORK_PROGRESS)
            ->values();

        $photoActivitiesByStatus = [
            ServiceStatus::MASUK->value => $service->activities
                ->filter(static fn (ServiceActivity $activity): bool => $activity->activity_type === ActivityType::INTAKE && $activity->photos->isNotEmpty())
                ->values(),
            ServiceStatus::PROSES->value => $workActivities
                ->filter(static fn (ServiceActivity $activity): bool => $activity->photos->isNotEmpty())
                ->values(),
            ServiceStatus::DIAMBIL->value => $service->activities
                ->filter(static fn (ServiceActivity $activity): bool => $activity->activity_type === ActivityType::HANDOVER && $activity->photos->isNotEmpty())
                ->values(),
        ];

        $technicians = $canTransfer
            ? User::query()->activeTechnicians()->get(['id', 'name', 'username', 'role'])
            : collect();

        return view('services.show', [
            'service' => $service,
            'financialSummary' => $financialSummary,
            'timeline' => $service->statusHistory,
            'workActivities' => $workActivities,
            'photoActivitiesByStatus' => $photoActivitiesByStatus,
            'technicians' => $technicians,
            'backUrl' => $backUrl,
            'currentUser' => $actor,
            'isOffice' => $isOffice,
            'isTechnician' => $isTechnician,
            'isAssignedTechnician' => $isAssignedTechnician,
            'isTerminalService' => $isTerminalService,
            'isDoneForTechnician' => $isDoneForTechnician,
            'canTechnicianAddDiagnosis' => $canTechnicianAddDiagnosis,
            'diagnoses' => $diagnoses,
            'latestDiagnosis' => $latestDiagnosis,
            'hasReviewedDiagnosis' => $hasReviewedDiagnosis,
            'editingDiagnosis' => $editingDiagnosis,
            'openDiagnosisForm' => $openDiagnosisForm,
            'isClaimTicket' => $isClaimTicket,
            'canOperate' => $canOperate,
            'canTransfer' => $canTransfer,
            'isReadOnlyAdmin' => $isReadOnlyAdmin,
            'isContinuingForOwner' => $isContinuingForOwner,
        ]);
    }

    public function assignTechnician(
        AssignTechnicianRequest $request,
        Service $service,
        TicketAssignmentService $assignmentService,
    ): RedirectResponse {
        /** @var User $actor */
        $actor = $request->user();

        $assignmentService->assign($service, $actor, $request->validated());

        $rawBack = $request->input('back');
        $back = is_scalar($rawBack) ? BackUrl::sanitize((string) $rawBack) : null;
        $routeParams = ['service' => $service];
        if ($back !== null && $back !== BackUrl::DEFAULT_SERVICES_PATH) {
            $routeParams['back'] = $back;
        }

        return redirect()
            ->route('services.show', $routeParams)
            ->with('status', 'Tiket berhasil dialihkan.');
    }
}
