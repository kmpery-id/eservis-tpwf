<?php

namespace App\Http\Requests\Tracking;

use App\Enums\ApprovalStatus;
use App\Models\Service;
use App\Services\PublicTrackingService;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Validation\Rule;

class StorePublicApprovalRequest extends FormRequest
{
    protected $errorBag = 'approval';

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
        $status = is_scalar($this->input('status')) ? strtoupper(trim((string) $this->input('status'))) : '';
        $note = is_scalar($this->input('note')) ? trim((string) $this->input('note')) : null;

        $this->merge([
            'status' => $status,
            'note' => $note === '' ? null : $note,
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'token' => ['required', 'string', 'min:12', 'max:200'],
            'status' => ['required', 'string', Rule::in([
                ApprovalStatus::APPROVED->value,
                ApprovalStatus::REJECTED->value,
            ])],
            'note' => ['nullable', 'string', 'max:1000'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'status.required' => 'Keputusan approval tidak valid.',
            'status.in' => 'Keputusan approval tidak valid.',
            'note.max' => 'Catatan terlalu panjang.',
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
