<?php

namespace App\Http\Requests\Services;

use App\Enums\ServiceStatus;
use App\Models\Service;
use App\Services\ActivityService;
use App\Services\ProgressService;
use App\Services\ServiceStatusService;
use Illuminate\Auth\Access\Response;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class UpdateServiceStatusRequest extends FormRequest
{
    protected $errorBag = 'status';

    public function authorize(): Response|bool
    {
        $user = $this->user();
        $service = $this->route('service');

        if ($user === null || ! $service instanceof Service) {
            return false;
        }

        if ($service->status === ServiceStatus::CLAIM_GARANSI) {
            if (! $user->isOffice()) {
                return Response::deny(ProgressService::ERROR_CLAIM_OFFICE_ONLY);
            }

            return Gate::forUser($user)->inspect('operate', $service);
        }

        if ($user->isOffice()) {
            return Gate::forUser($user)->inspect('operate', $service);
        }

        if ($service->technician_id !== $user->id) {
            abort(404, ActivityService::ERROR_NOT_ASSIGNED);
        }

        return Response::allow();
    }

    protected function prepareForValidation(): void
    {
        $rawStatus = $this->input('status');
        $rawNote = $this->input('note');
        $rawAmount = $this->input('duration_amount');
        $rawUnit = $this->input('duration_unit');

        $note = is_scalar($rawNote) && trim((string) $rawNote) !== ''
            ? trim((string) $rawNote)
            : null;

        $durationAmount = is_scalar($rawAmount) && trim((string) $rawAmount) !== ''
            ? trim((string) $rawAmount)
            : null;

        $durationUnit = is_scalar($rawUnit) && trim((string) $rawUnit) !== ''
            ? strtoupper(trim((string) $rawUnit))
            : null;

        $this->merge([
            'status' => is_scalar($rawStatus) ? trim((string) $rawStatus) : '',
            'note' => $note,
            'duration_amount' => $durationAmount,
            'duration_unit' => $durationUnit,
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'status' => ['required', 'string', Rule::in(ServiceStatusService::validValues())],
            'note' => ['nullable', 'string', 'max:2000'],
            'duration_amount' => ['nullable'],
            'duration_unit' => ['nullable', 'string'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'status.required' => 'Status tujuan wajib dipilih.',
            'status.in' => 'Status tujuan tidak valid.',
        ];
    }
}
