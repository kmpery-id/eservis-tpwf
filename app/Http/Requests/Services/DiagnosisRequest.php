<?php

namespace App\Http\Requests\Services;

use App\Models\Diagnosis;
use App\Models\Service;
use App\Services\ServiceStatusService;
use Illuminate\Auth\Access\Response;
use Illuminate\Foundation\Http\FormRequest;

class DiagnosisRequest extends FormRequest
{
    protected $errorBag = 'diagnosis';

    public function authorize(): Response|bool
    {
        $user = $this->user();
        if ($user === null) {
            return false;
        }

        if (! $user->isTechnician()) {
            return Response::deny('Akses tidak diizinkan.');
        }

        $diagnosis = $this->route('diagnosis');
        $service = $diagnosis instanceof Diagnosis
            ? $diagnosis->service
            : $this->route('service');

        if (! $service instanceof Service || $service->technician_id !== $user->id) {
            abort(404, 'Service tidak ditemukan atau bukan tugas Anda.');
        }

        if (
            $diagnosis instanceof Diagnosis
            && ! ServiceStatusService::isTerminal($service->status)
            && $diagnosis->technician_id !== $user->id
        ) {
            return Response::deny('Diagnosis bukan milik teknisi ini.');
        }

        return Response::allow();
    }

    protected function prepareForValidation(): void
    {
        $normalizeOptional = static function (mixed $value): ?string {
            if (! is_scalar($value)) {
                return null;
            }

            $trimmed = trim((string) $value);

            return $trimmed !== '' ? $trimmed : null;
        };

        $rawDiagnosis = $this->input('diagnosis');

        $this->merge([
            'diagnosis' => is_scalar($rawDiagnosis) ? trim((string) $rawDiagnosis) : '',
            'damage_found' => $normalizeOptional($this->input('damage_found')),
            'recommended_action' => $normalizeOptional($this->input('recommended_action')),
            'technician_note' => $normalizeOptional($this->input('technician_note')),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'diagnosis' => ['required', 'string', 'min:3', 'max:2000'],
            'damage_found' => ['nullable', 'string', 'max:1000'],
            'recommended_action' => ['nullable', 'string', 'max:1000'],
            'technician_note' => ['nullable', 'string', 'max:1000'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'diagnosis.required' => 'Hasil diagnosis wajib diisi minimal 3 karakter.',
            'diagnosis.min' => 'Hasil diagnosis wajib diisi minimal 3 karakter.',
        ];
    }
}
