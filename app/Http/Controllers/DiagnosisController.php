<?php

namespace App\Http\Controllers;

use App\Http\Requests\Services\DiagnosisRequest;
use App\Models\Diagnosis;
use App\Models\Service;
use App\Models\User;
use App\Services\DiagnosisService;
use App\Support\BackUrl;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class DiagnosisController extends Controller
{
    public function startCheck(
        Request $request,
        Service $service,
        DiagnosisService $diagnosisService,
    ): RedirectResponse {
        /** @var User $actor */
        $actor = $request->user();

        $diagnosisService->startCheck($service, $actor);

        return $this->redirectToService($request, $service->id, 'Pemeriksaan dimulai.');
    }

    public function store(
        DiagnosisRequest $request,
        Service $service,
        DiagnosisService $diagnosisService,
    ): RedirectResponse {
        /** @var User $actor */
        $actor = $request->user();

        $diagnosisService->create($service, $actor, $request->validated());

        return $this->redirectToService($request, $service->id, 'Draft diagnosis berhasil disimpan.');
    }

    public function update(
        DiagnosisRequest $request,
        Diagnosis $diagnosis,
        DiagnosisService $diagnosisService,
    ): RedirectResponse {
        /** @var User $actor */
        $actor = $request->user();

        $diagnosisService->update($diagnosis, $actor, $request->validated());

        return $this->redirectToService($request, $diagnosis->service_id, 'Draft diagnosis berhasil diperbarui.');
    }

    public function submit(
        Request $request,
        Diagnosis $diagnosis,
        DiagnosisService $diagnosisService,
    ): RedirectResponse {
        /** @var User $actor */
        $actor = $request->user();

        $diagnosisService->submit($diagnosis, $actor);

        return $this->redirectToService($request, $diagnosis->service_id, 'Diagnosis dikirim ke Admin Service.');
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
