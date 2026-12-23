<?php

namespace App\Http\Controllers;

use App\Http\Requests\Tracking\StorePublicApprovalRequest;
use App\Http\Requests\Tracking\StorePublicReviewRequest;
use App\Services\ApprovalService;
use App\Services\PublicTrackingService;
use App\Services\ReviewService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\View\View;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

class PublicTrackingController extends Controller
{
    public function __construct(
        private readonly PublicTrackingService $trackingService,
        private readonly ApprovalService $approvalService,
        private readonly ReviewService $reviewService,
    ) {}

    public function index(Request $request): View|RedirectResponse
    {
        $isLookup = $request->boolean('lookup')
            || $request->query->has('service_code')
            || $request->query->has('phone');

        $searchCode = is_scalar($request->query('service_code'))
            ? trim((string) $request->query('service_code'))
            : '';
        $searchPhone = is_scalar($request->query('phone'))
            ? trim((string) $request->query('phone'))
            : '';

        if ($isLookup) {
            if ($searchCode === '') {
                return view('tracking.show', $this->emptyViewData(
                    error: 'Kode service wajib diisi.',
                    searchCode: $searchCode,
                    searchPhone: $searchPhone,
                ));
            }

            if ($searchPhone === '') {
                return view('tracking.show', $this->emptyViewData(
                    error: 'Nomor HP wajib diisi.',
                    searchCode: $searchCode,
                    searchPhone: $searchPhone,
                ));
            }

            return redirect()->route('tracking.show', [
                'serviceCode' => $searchCode,
                'phone' => $searchPhone,
            ]);
        }

        return view('tracking.show', $this->emptyViewData());
    }

    public function show(Request $request, string $serviceCode): View|Response|JsonResponse
    {
        $trimmedCode = trim($serviceCode);
        $service = $this->trackingService->findByCode($trimmedCode);

        if ($service === null) {
            $message = 'Data tracking tidak ditemukan.';

            if ($request->expectsJson()) {
                return response()->json(['error' => $message], 404);
            }

            return response()->view('tracking.show', $this->emptyViewData(
                error: $message,
                searchCode: $trimmedCode,
                searchPhone: is_scalar($request->query('phone')) ? trim((string) $request->query('phone')) : '',
            ), 404);
        }

        $token = is_scalar($request->query('token')) ? (string) $request->query('token') : null;
        $phone = is_scalar($request->query('phone')) ? (string) $request->query('phone') : null;

        $tokenValid = $this->trackingService->isPublicTokenValid($service, $token);
        $phoneValid = $this->trackingService->isPhoneValid($service, $phone);

        if (! $tokenValid && ! $phoneValid) {
            $message = 'Kode tracking membutuhkan token QR atau nomor HP pelanggan.';

            if ($request->expectsJson()) {
                return response()->json(['error' => $message], 403);
            }

            return response()->view('tracking.show', $this->emptyViewData(
                error: $message,
                searchCode: $trimmedCode,
                searchPhone: is_string($phone) ? trim($phone) : '',
            ), 403);
        }

        $payload = $this->trackingService->payload($service);

        if ($request->expectsJson()) {
            return response()->json($payload);
        }

        return view('tracking.show', $this->trackingViewData(
            payload: $payload,
            hasValidToken: $tokenValid,
            validToken: $tokenValid ? (string) $token : '',
            reviewJustSubmitted: (bool) $request->session()->get('review_just_submitted', false),
        ));
    }

    public function decideApproval(StorePublicApprovalRequest $request, string $serviceCode): JsonResponse|RedirectResponse|Response
    {
        $service = $request->trackingServiceModel();
        $token = (string) $request->validated('token');

        try {
            $approval = $this->approvalService->recordCustomerDecision($service, $request->validated());
        } catch (ConflictHttpException $exception) {
            if ($request->expectsJson()) {
                return response()->json(['error' => $exception->getMessage()], 409);
            }

            $fresh = $this->trackingService->findByCode($service->service_code) ?? $service;

            return response()->view('tracking.show', $this->trackingViewData(
                payload: $this->trackingService->payload($fresh),
                hasValidToken: true,
                validToken: $token,
                error: $exception->getMessage(),
            ), 409);
        }

        $fresh = $this->trackingService->findByCode($service->service_code) ?? $service;
        $payload = $this->trackingService->payload($fresh);

        if ($request->expectsJson()) {
            return response()->json([
                'approval' => [
                    'id' => $approval->id,
                    'approvalCode' => $approval->approval_code,
                    'status' => $approval->status->value,
                    'note' => $approval->note,
                    'confirmationSource' => $approval->confirmation_source->value,
                    'confirmedAt' => $approval->confirmed_at?->toIso8601String(),
                ],
                'tracking' => $payload,
            ], 201);
        }

        $statusMessage = $approval->status->value === 'APPROVED'
            ? 'Pengajuan servis telah disetujui. Teknisi akan melanjutkan pengerjaan.'
            : 'Pengajuan servis telah ditolak dan tercatat.';

        return redirect()
            ->route('tracking.show', ['serviceCode' => $service->service_code, 'token' => $token])
            ->with('status', $statusMessage);
    }

    public function submitReview(StorePublicReviewRequest $request, string $serviceCode): JsonResponse|RedirectResponse|Response
    {
        $service = $request->trackingServiceModel();
        $token = (string) $request->validated('token');

        try {
            $this->reviewService->submit($service, $request->validated());
        } catch (ConflictHttpException $exception) {
            if ($request->expectsJson()) {
                return response()->json(['error' => $exception->getMessage()], 409);
            }

            $fresh = $this->trackingService->findByCode($service->service_code) ?? $service;

            return response()->view('tracking.show', $this->trackingViewData(
                payload: $this->trackingService->payload($fresh),
                hasValidToken: true,
                validToken: $token,
                reviewError: $exception->getMessage(),
            ), 409);
        }

        $fresh = $this->trackingService->findByCode($service->service_code) ?? $service;
        $payload = $this->trackingService->payload($fresh);

        if ($request->expectsJson()) {
            return response()->json(['tracking' => $payload], 201);
        }

        return redirect()
            ->route('tracking.show', ['serviceCode' => $service->service_code, 'token' => $token])
            ->with('review_just_submitted', true);
    }

    /**
     * @return array<string, mixed>
     */
    private function emptyViewData(
        string $error = '',
        string $searchCode = '',
        string $searchPhone = '',
    ): array {
        return [
            'tracking' => null,
            'error' => $error,
            'reviewError' => '',
            'searchCode' => $searchCode,
            'searchPhone' => $searchPhone,
            'hasValidToken' => false,
            'validToken' => '',
            'reviewJustSubmitted' => false,
        ];
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    private function trackingViewData(
        array $payload,
        bool $hasValidToken,
        string $validToken,
        string $error = '',
        string $reviewError = '',
        bool $reviewJustSubmitted = false,
    ): array {
        $currentStepIndex = PublicTrackingService::resolveStepIndex(
            (string) $payload['status'],
            $payload['timeline'],
        );
        $progressPercent = PublicTrackingService::progressPercent($currentStepIndex);

        $stepStatuses = array_column(PublicTrackingService::PUBLIC_STEPS, 'status');
        $currentStatusNote = null;
        if (! in_array($payload['status'], $stepStatuses, true)) {
            for ($i = count($payload['timeline']) - 1; $i >= 0; $i--) {
                if (($payload['timeline'][$i]['status'] ?? null) === $payload['status']) {
                    $currentStatusNote = $payload['timeline'][$i]['note'] ?? null;
                    break;
                }
            }
        }

        return [
            'tracking' => $payload,
            'error' => $error,
            'reviewError' => $reviewError,
            'searchCode' => (string) $payload['serviceCode'],
            'searchPhone' => '',
            'hasValidToken' => $hasValidToken,
            'validToken' => $hasValidToken ? $validToken : '',
            'currentStepIndex' => $currentStepIndex,
            'progressPercent' => $progressPercent,
            'currentStatusNote' => $currentStatusNote,
            'reviewJustSubmitted' => $reviewJustSubmitted,
        ];
    }
}
