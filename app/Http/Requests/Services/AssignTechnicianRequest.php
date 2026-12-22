<?php

namespace App\Http\Requests\Services;

use App\Models\Service;
use App\Services\TicketAssignmentService;
use Illuminate\Auth\Access\Response;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class AssignTechnicianRequest extends FormRequest
{
    protected $errorBag = 'transfer';

    public function authorize(): Response|bool
    {
        $service = $this->route('service');
        if (! $service instanceof Service || $this->user() === null) {
            return false;
        }

        return Gate::forUser($this->user())->inspect('operate', $service);
    }

    protected function prepareForValidation(): void
    {
        $transferType = $this->input('transfer_type');
        $normalizedType = is_scalar($transferType) && trim((string) $transferType) !== ''
            ? trim((string) $transferType)
            : TicketAssignmentService::TRANSFER_TECHNICIAN;

        $rawTechnicianId = $this->input('technician_id');
        $technicianId = ($normalizedType === TicketAssignmentService::TRANSFER_WARRANTY_CLAIM || $rawTechnicianId === null || $rawTechnicianId === '')
            ? null
            : (is_scalar($rawTechnicianId) ? trim((string) $rawTechnicianId) : null);

        $reason = is_scalar($this->input('reason')) ? trim((string) $this->input('reason')) : '';

        $this->merge([
            'transfer_type' => $normalizedType,
            'technician_id' => $technicianId,
            'reason' => $reason,
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'transfer_type' => [
                'required',
                'string',
                Rule::in([
                    TicketAssignmentService::TRANSFER_TECHNICIAN,
                    TicketAssignmentService::TRANSFER_WARRANTY_CLAIM,
                ]),
            ],
            'technician_id' => ['nullable', 'integer'],
            'reason' => ['required', 'string', 'min:3', 'max:1000'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'transfer_type.required' => 'Jenis pengalihan tiket wajib dipilih.',
            'transfer_type.in' => 'Jenis pengalihan tiket tidak valid.',
            'technician_id.integer' => 'Teknisi tidak ditemukan.',
            'reason.required' => 'Alasan pengalihan minimal 3 karakter.',
            'reason.min' => 'Alasan pengalihan minimal 3 karakter.',
        ];
    }
}
