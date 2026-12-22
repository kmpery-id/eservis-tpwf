<?php

namespace App\Http\Controllers;

use App\Http\Requests\Services\StoreServiceIntakeRequest;
use App\Models\Service;
use App\Models\User;
use App\Services\ServiceIntakeService;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

class ServiceController extends Controller
{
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

    // TODO(T07): Ganti halaman detail sementara ini dengan halaman detail tiket lengkap di T07.
    public function show(Service $service): View
    {
        $service->load(['customer', 'device', 'technician', 'activities.photos']);

        $photos = $service->activities->flatMap->photos;

        return view('services.show', [
            'service' => $service,
            'photos' => $photos,
        ]);
    }
}
