<?php

namespace App\Http\Controllers;

use App\Enums\ActivityType;
use App\Enums\ApprovalStatus;
use App\Enums\DiagnosisSubmission;
use App\Enums\ItemType;
use App\Enums\Role;
use App\Enums\ServiceStatus;
use App\Enums\WaEventType;
use App\Http\Requests\Services\AssignTechnicianRequest;
use App\Http\Requests\Services\StoreServiceIntakeRequest;
use App\Models\Diagnosis;
use App\Models\Service;
use App\Models\ServiceActivity;
use App\Models\ServiceItem;
use App\Models\User;
use App\Models\WaOutboxMessage;
use App\Services\FinancialSummary;
use App\Services\ProgressService;
use App\Services\ServiceFeeGuard;
use App\Services\ServiceIntakeService;
use App\Services\ServiceListQuery;
use App\Services\ServiceStatusService;
use App\Services\TicketAssignmentService;
use App\Services\WhatsApp\WaOutbox;
use App\Services\WhatsApp\WaSidecarClient;
use App\Services\WhatsApp\WaTemplates;
use App\Support\BackUrl;
use App\Support\Phone;
use App\Support\QrCodeSvg;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;
use Throwable;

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
            ->with('status', 'Tiket servis berhasil dibuat.')
            ->with('intake_receipt_url', route('services.receipt', $service));
    }

    public function show(
        Request $request,
        Service $service,
        ServiceFeeGuard $feeGuard,
        WaOutbox $waOutbox,
        WaTemplates $waTemplates,
        WaSidecarClient $waClient,
    ): View {
        /** @var User $actor */
        $actor = $request->user();
        Gate::authorize('view', $service);

        $isOffice = $actor->isOffice();

        $relations = [
            'customer',
            'device',
            'technician',
            'creator',
            'items' => fn ($query) => $query
                ->withExists('approvalItems as has_approval_history')
                ->orderBy('created_at')
                ->orderBy('id'),
            'payments' => fn ($query) => $query
                ->leftJoin('users as payment_receivers', 'payment_receivers.id', '=', 'payments.received_by')
                ->select([
                    'payments.*',
                    'payment_receivers.name as receiver_name',
                    'payment_receivers.role as receiver_role',
                ])
                ->orderBy('payments.paid_at')
                ->orderBy('payments.id'),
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
        ];

        if ($service->status === ServiceStatus::DIAMBIL) {
            $relations[] = 'review';
        }

        if ($isOffice) {
            $relations['approvals'] = fn ($query) => $query
                ->with([
                    'confirmer',
                    'items' => fn ($itemQuery) => $itemQuery->orderBy('id'),
                ])
                ->orderByDesc('confirmed_at')
                ->orderByDesc('id');
        }

        $service->load($relations);

        foreach ($service->payments as $payment) {
            $receiverName = $payment->getAttribute('receiver_name');
            $receiverRole = $payment->getAttribute('receiver_role');
            if (is_string($receiverName) && $receiverName !== '') {
                $receiver = new User;
                $receiver->forceFill([
                    'id' => $payment->received_by,
                    'name' => $receiverName,
                    'role' => is_string($receiverRole) ? Role::tryFrom($receiverRole) : null,
                ]);
                $payment->setRelation('receiver', $receiver);
            }
        }

        $financialSummary = FinancialSummary::forService($service);
        $backUrl = BackUrl::sanitize(is_scalar($request->query('back')) ? (string) $request->query('back') : null);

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

        $components = $service->items
            ->filter(static fn (ServiceItem $item): bool => $item->item_type === ItemType::COMPONENT)
            ->values();
        $serviceFees = $service->items
            ->filter(static fn (ServiceItem $item): bool => $item->item_type === ItemType::SERVICE)
            ->values();
        $pendingItems = $service->items
            ->filter(static fn (ServiceItem $item): bool => $item->approval_status === ApprovalStatus::PENDING)
            ->values();
        $pendingComponents = $pendingItems
            ->filter(static fn (ServiceItem $item): bool => $item->item_type === ItemType::COMPONENT)
            ->values();
        $pendingServiceFees = $pendingItems
            ->filter(static fn (ServiceItem $item): bool => $item->item_type === ItemType::SERVICE)
            ->values();

        $hasPendingServiceFee = $pendingServiceFees->isNotEmpty();
        $totalEstimateServiceFees = (int) $serviceFees->sum(static fn (ServiceItem $item): int => (int) ($item->subtotal ?? 0));
        $pendingServiceFeeTotal = (int) $pendingServiceFees->sum(static fn (ServiceItem $item): int => (int) ($item->subtotal ?? 0));
        $serviceFeeMutable = $feeGuard->isMutable($service, $financialSummary);
        $canAdminAddComponent = $canOperate
            && $latestDiagnosis !== null
            && in_array($latestDiagnosis->submission_status, [DiagnosisSubmission::SUBMITTED, DiagnosisSubmission::REVIEWED], true)
            && ! $isTerminalService;

        $approvals = $isOffice ? $service->approvals : collect();
        $latestApproval = $approvals->first();
        $estimateApprovalStatus = $service->status === ServiceStatus::MENUNGGU_PERSETUJUAN && $pendingItems->isNotEmpty()
            ? ServiceStatus::MENUNGGU_PERSETUJUAN
            : $latestApproval?->status;

        $editingServiceFee = null;
        if ($canOperate && $serviceFeeMutable && $latestDiagnosis !== null) {
            $requestedEditItemId = $request->query('edit_item');
            if (is_scalar($requestedEditItemId) && ctype_digit((string) $requestedEditItemId)) {
                $candidate = $serviceFees->firstWhere('id', (int) $requestedEditItemId);
                if (
                    $candidate instanceof ServiceItem
                    && in_array($candidate->approval_status, [ApprovalStatus::PENDING, ApprovalStatus::REVISION_REQUESTED], true)
                ) {
                    $editingServiceFee = $candidate;
                }
            }

            if ($editingServiceFee === null && $request->old('_estimate_form') === 'service_fee_edit') {
                $oldEditItemId = $request->old('_edit_item_id');
                if (is_scalar($oldEditItemId) && ctype_digit((string) $oldEditItemId)) {
                    $candidate = $serviceFees->firstWhere('id', (int) $oldEditItemId);
                    if (
                        $candidate instanceof ServiceItem
                        && in_array($candidate->approval_status, [ApprovalStatus::PENDING, ApprovalStatus::REVISION_REQUESTED], true)
                    ) {
                        $editingServiceFee = $candidate;
                    }
                }
            }
        }

        $openComponentForm = $canAdminAddComponent && (
            $request->boolean('add_component')
            || $request->old('_estimate_form') === 'component'
        );

        $canShowApprovalButton = $isOffice && $canOperate && ! $isClaimTicket;
        $openApprovalModal = $canShowApprovalButton && (
            $request->boolean('approval')
            || ($request->session()->get('errors')?->hasBag('approval') ?? false)
        );

        $canRecordPayment = $isOffice && $canOperate && $service->status !== ServiceStatus::DIAMBIL;
        $openPaymentModal = $canRecordPayment && (
            $request->boolean('payment')
            || ($request->session()->get('errors')?->hasBag('payment') ?? false)
        );
        $fillFinalPaymentRequested = $canRecordPayment && $request->boolean('fill_final');

        $isClaimInProgress = $service->status === ServiceStatus::CLAIM_GARANSI;
        $isSidebarTerminal = in_array($service->status, [
            ServiceStatus::SELESAI,
            ServiceStatus::MENUNGGU_DIAMBIL,
            ServiceStatus::DIAMBIL,
            ServiceStatus::DITOLAK_PELANGGAN,
            ServiceStatus::DIBATALKAN,
        ], true);
        $canMarkReady = $canOperate && $service->status === ServiceStatus::SELESAI;
        $canPickup = $canOperate && $service->status === ServiceStatus::MENUNGGU_DIAMBIL;
        $canShowOfficeStatusBlock = $canOperate && (! $isSidebarTerminal || $canMarkReady || $canPickup);
        $manualStatuses = $isClaimInProgress
            ? [ServiceStatus::DIBATALKAN]
            : ProgressService::OFFICE_MANUAL_STATUSES;
        $noCharge = $financialSummary->serviceCost <= 0;
        $pickupBlockedByPayment = ! $noCharge
            && $financialSummary->paymentStatus !== FinancialSummary::STATUS_LUNAS;
        $canAddWorkActivity = ($isAssignedTechnician && in_array($service->status, [
            ServiceStatus::PROSES,
            ServiceStatus::MENUNGGU_SPAREPART,
        ], true)) || ($canOperate && $isClaimInProgress);
        $canOpenComponentWait = ($isAssignedTechnician || $canOperate)
            && $service->status === ServiceStatus::PROSES;
        $technicianProgressStatuses = match ($service->status) {
            ServiceStatus::PROSES => [ServiceStatus::MENUNGGU_SPAREPART, ServiceStatus::SELESAI],
            ServiceStatus::MENUNGGU_SPAREPART => [ServiceStatus::PROSES],
            default => [],
        };

        $requestedModal = is_scalar($request->query('modal')) ? trim((string) $request->query('modal')) : '';
        $errorBags = $request->session()->get('errors');
        $openComponentWaitModal = $canOpenComponentWait && (
            $requestedModal === 'component-wait'
            || (($errorBags?->hasBag('status') ?? false) && $request->old('_status_modal') === 'component_wait')
        );
        $openActivityModal = $canAddWorkActivity && (
            $requestedModal === 'activity'
            || ($errorBags?->hasBag('activity') ?? false)
        );
        $openPickupModal = $canPickup && (
            (! $pickupBlockedByPayment && $requestedModal === 'pickup')
            || ($errorBags?->hasBag('pickup') ?? false)
        );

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

        $trackingUrl = null;
        $trackingQrSvg = null;
        $waEnabled = false;
        $waConnected = false;
        $waSettings = null;
        $waMessages = collect();
        $waContactMessages = collect();
        $waMissingEvents = [];
        $waContactTemplate = '';
        $waCustomerPhone = '';
        $waMeUrl = '';
        $openWaContactModal = false;

        if ($isOffice) {
            $trackingUrl = route('tracking.show', [
                'serviceCode' => $service->service_code,
                'token' => $service->public_token,
            ]);
            try {
                $trackingQrSvg = QrCodeSvg::render($trackingUrl, 200);
            } catch (Throwable) {
                $trackingQrSvg = null;
            }

            $waEnabled = $waClient->isEnabled();
            $waSettings = $waOutbox->getSettings();
            if ($waEnabled) {
                $sidecarStatus = $waClient->status();
                $waConnected = $sidecarStatus['ok'] && $sidecarStatus['state'] === 'open';
            }

            $waMessages = $waOutbox->listForService($service->id);
            $waContactMessages = $waMessages
                ->filter(static fn (WaOutboxMessage $row): bool => $row->event_type === WaEventType::CONTACT)
                ->values();
            $waMissingEvents = $waOutbox->missingTicketEvents(
                (bool) $service->wa_notify,
                $service->status,
                $waMessages,
            );
            $waContactTemplate = $waTemplates->buildCustomerContactMessage($service);
            $waCustomerPhone = (string) ($service->customer?->normalized_phone ?: Phone::normalize((string) ($service->customer?->phone ?? '')));
            $waMeUrl = $waTemplates->waMeUrl($waCustomerPhone, $waContactTemplate);
            $openWaContactModal = $requestedModal === 'whatsapp'
                || ($errorBags?->hasBag('wa_contact') ?? false);
        }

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
            'components' => $components,
            'serviceFees' => $serviceFees,
            'pendingItems' => $pendingItems,
            'pendingComponents' => $pendingComponents,
            'pendingServiceFees' => $pendingServiceFees,
            'hasPendingServiceFee' => $hasPendingServiceFee,
            'totalEstimateServiceFees' => $totalEstimateServiceFees,
            'pendingServiceFeeTotal' => $pendingServiceFeeTotal,
            'serviceFeeMutable' => $serviceFeeMutable,
            'canAdminAddComponent' => $canAdminAddComponent,
            'approvals' => $approvals,
            'estimateApprovalStatus' => $estimateApprovalStatus,
            'editingServiceFee' => $editingServiceFee,
            'openComponentForm' => $openComponentForm,
            'canShowApprovalButton' => $canShowApprovalButton,
            'openApprovalModal' => $openApprovalModal,
            'canRecordPayment' => $canRecordPayment,
            'openPaymentModal' => $openPaymentModal,
            'fillFinalPaymentRequested' => $fillFinalPaymentRequested,
            'isClaimInProgress' => $isClaimInProgress,
            'isSidebarTerminal' => $isSidebarTerminal,
            'canMarkReady' => $canMarkReady,
            'canPickup' => $canPickup,
            'canShowOfficeStatusBlock' => $canShowOfficeStatusBlock,
            'manualStatuses' => $manualStatuses,
            'noCharge' => $noCharge,
            'pickupBlockedByPayment' => $pickupBlockedByPayment,
            'canAddWorkActivity' => $canAddWorkActivity,
            'canOpenComponentWait' => $canOpenComponentWait,
            'technicianProgressStatuses' => $technicianProgressStatuses,
            'openComponentWaitModal' => $openComponentWaitModal,
            'openActivityModal' => $openActivityModal,
            'openPickupModal' => $openPickupModal,
            'trackingUrl' => $trackingUrl,
            'trackingQrSvg' => $trackingQrSvg,
            'waEnabled' => $waEnabled,
            'waConnected' => $waConnected,
            'waSettings' => $waSettings,
            'waMessages' => $waMessages,
            'waContactMessages' => $waContactMessages,
            'waMissingEvents' => $waMissingEvents,
            'waContactTemplate' => $waContactTemplate,
            'waCustomerPhone' => $waCustomerPhone,
            'waMeUrl' => $waMeUrl,
            'openWaContactModal' => $openWaContactModal,
        ]);
    }

    public function statusPoll(Request $request, Service $service): JsonResponse
    {
        Gate::authorize('view', $service);

        return response()->json([
            'status' => $service->status->value,
            'updatedAt' => $service->updated_at?->toIso8601String(),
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
