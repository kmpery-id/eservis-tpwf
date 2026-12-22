<?php

namespace App\Http\Controllers;

use App\Http\Requests\Services\StoreActivityRequest;
use App\Models\Service;
use App\Models\User;
use App\Services\ActivityService;
use App\Support\BackUrl;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class ActivityController extends Controller
{
    public function store(
        StoreActivityRequest $request,
        Service $service,
        ActivityService $activityService,
    ): RedirectResponse {
        /** @var User $actor */
        $actor = $request->user();

        $activityService->add(
            service: $service,
            actor: $actor,
            data: $request->validated(),
            photos: $request->photoFiles(),
        );

        return $this->redirectToService(
            $request,
            $service->id,
            'Aktivitas berhasil ditambahkan.',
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
