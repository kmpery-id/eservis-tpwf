<?php

namespace App\Http\Controllers;

use App\Http\Requests\Services\PickupServiceRequest;
use App\Http\Requests\Services\UpdateServiceStatusRequest;
use App\Models\Service;
use App\Models\User;
use App\Services\ProgressService;
use App\Support\BackUrl;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class ProgressController extends Controller
{
    public function updateStatus(
        UpdateServiceStatusRequest $request,
        Service $service,
        ProgressService $progressService,
    ): RedirectResponse {
        /** @var User $actor */
        $actor = $request->user();

        $progressService->updateStatus($service, $actor, $request->validated());

        return $this->redirectToService(
            $request,
            $service->id,
            'Status service berhasil diperbarui.',
        );
    }

    public function readyForPickup(
        Request $request,
        Service $service,
        ProgressService $progressService,
    ): RedirectResponse {
        /** @var User $actor */
        $actor = $request->user();

        $progressService->markReadyForPickup($service, $actor);

        return $this->redirectToService(
            $request,
            $service->id,
            'Perangkat ditandai siap diambil.',
        );
    }

    public function pickup(
        PickupServiceRequest $request,
        Service $service,
        ProgressService $progressService,
    ): RedirectResponse {
        /** @var User $actor */
        $actor = $request->user();

        $progressService->pickup(
            service: $service,
            actor: $actor,
            note: $request->validated('note'),
            photos: $request->photoFiles(),
        );

        return $this->redirectToService(
            $request,
            $service->id,
            'Perangkat berhasil diserahkan kepada pelanggan.',
        );
    }

    private function redirectToService(Request $request, int $serviceId, string $message): RedirectResponse
    {
        $rawBack = $request->input('back');
        $back = is_scalar($rawBack) ? BackUrl::sanitize((string) $rawBack) : null;

        $routeParams = ['service' => $serviceId];
        if ($back !== null && $back !== BackUrl::DEFAULT_SERVICES_PATH) {
            $routeParams['back'] = $back;
        }

        return redirect()
            ->route('services.show', $routeParams)
            ->with('status', $message);
    }
}
