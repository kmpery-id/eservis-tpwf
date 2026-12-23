<?php

namespace App\Http\Requests\Tracking;

use App\Enums\AdminServiceRating;
use App\Enums\ReviewResolution;
use App\Models\Service;
use App\Services\PublicTrackingService;
use App\Support\ReviewMeta;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Validation\Rule;

class StorePublicReviewRequest extends FormRequest
{
    protected $errorBag = 'review';

    private ?Service $resolvedService = null;

    public function authorize(): bool
    {
        $trackingService = app(PublicTrackingService::class);
        $serviceCode = is_scalar($this->route('serviceCode')) ? (string) $this->route('serviceCode') : '';
        $token = is_scalar($this->input('token')) ? (string) $this->input('token') : null;

        $service = $trackingService->findByCode($serviceCode);
        if (! $trackingService->isPublicTokenValid($service, $token)) {
            return false;
        }

        $this->resolvedService = $service;

        return true;
    }

    protected function failedAuthorization(): void
    {
        $message = 'Token tracking tidak valid.';

        if ($this->expectsJson()) {
            throw new HttpResponseException(
                response()->json(['error' => $message], 403),
            );
        }

        $serviceCode = is_scalar($this->route('serviceCode')) ? trim((string) $this->route('serviceCode')) : '';

        throw new HttpResponseException(
            response()->view('tracking.show', [
                'tracking' => null,
                'error' => $message,
                'searchCode' => $serviceCode,
                'searchPhone' => '',
                'hasValidToken' => false,
                'validToken' => '',
                'reviewError' => '',
                'reviewJustSubmitted' => false,
            ], 403),
        );
    }

    protected function prepareForValidation(): void
    {
        $rawAdminService = $this->input('admin_service');
        if ($rawAdminService === null || $rawAdminService === '') {
            $rawAdminService = $this->input('adminService');
        }

        $resolution = is_scalar($this->input('resolution'))
            ? strtoupper(trim((string) $this->input('resolution')))
            : '';
        $adminService = is_scalar($rawAdminService)
            ? strtoupper(trim((string) $rawAdminService))
            : '';
        $comment = is_scalar($this->input('comment'))
            ? trim((string) $this->input('comment'))
            : '';

        $this->merge([
            'resolution' => $resolution,
            'admin_service' => $adminService,
            'comment' => $comment,
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'token' => ['required', 'string', 'min:12', 'max:200'],
            'rating' => ['required', 'integer', 'min:1', 'max:5'],
            'resolution' => ['required', 'string', Rule::in(array_map(
                static fn (ReviewResolution $case): string => $case->value,
                ReviewResolution::cases(),
            ))],
            'admin_service' => ['required', 'string', Rule::in(array_map(
                static fn (AdminServiceRating $case): string => $case->value,
                AdminServiceRating::cases(),
            ))],
            'comment' => ['nullable', 'string', 'max:'.ReviewMeta::COMMENT_MAX_LENGTH],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'rating.required' => 'Rating minimal 1 bintang.',
            'rating.integer' => 'Rating minimal 1 bintang.',
            'rating.min' => 'Rating minimal 1 bintang.',
            'rating.max' => 'Rating maksimal 5 bintang.',
            'resolution.required' => 'Pilih apakah masalah perangkat sudah teratasi.',
            'resolution.in' => 'Pilih apakah masalah perangkat sudah teratasi.',
            'admin_service.required' => 'Pilih penilaian pelayanan admin.',
            'admin_service.in' => 'Pilih penilaian pelayanan admin.',
            'comment.string' => 'Komentar maksimal 500 karakter.',
            'comment.max' => 'Komentar maksimal 500 karakter.',
        ];
    }

    protected function getRedirectUrl(): string
    {
        if ($this->resolvedService !== null) {
            return route('tracking.show', [
                'serviceCode' => $this->resolvedService->service_code,
                'token' => (string) $this->input('token'),
            ]);
        }

        return route('tracking.index');
    }

    public function trackingServiceModel(): Service
    {
        return $this->resolvedService ?? abort(403, 'Token tracking tidak valid.');
    }
}
