<?php

namespace App\Http\Controllers;

use App\Http\Requests\Services\RecordApprovalRequest;
use App\Models\Service;
use App\Models\User;
use App\Services\ApprovalService;
use App\Support\BackUrl;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class ApprovalController extends Controller
{
    public function store(
        RecordApprovalRequest $request,
        Service $service,
        ApprovalService $approvalService,
    ): RedirectResponse {
        /** @var User $actor */
        $actor = $request->user();

        $approval = $approvalService->record($service, $actor, $request->validated());

        return $this->redirectToService(
            $request,
            $service->id,
            "Approval {$approval->approval_code} berhasil dicatat.",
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
