<?php

namespace App\Http\Requests\Services;

use App\Enums\ApprovalStatus;
use App\Models\Service;
use Illuminate\Auth\Access\Response;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class RecordApprovalRequest extends FormRequest
{
    protected $errorBag = 'approval';

    public function authorize(): Response|bool
    {
        $user = $this->user();
        $service = $this->route('service');

        if ($user === null || ! $service instanceof Service) {
            return false;
        }

        return Gate::forUser($user)->inspect('operate', $service);
    }

    protected function prepareForValidation(): void
    {
        $rawStatus = $this->input('status');
        $rawNote = $this->input('note');

        $note = is_scalar($rawNote) && trim((string) $rawNote) !== ''
            ? trim((string) $rawNote)
            : null;

        $this->merge([
            'status' => is_scalar($rawStatus) ? trim((string) $rawStatus) : '',
            'note' => $note,
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'status' => [
                'required',
                'string',
                Rule::in([
                    ApprovalStatus::APPROVED->value,
                    ApprovalStatus::REJECTED->value,
                    ApprovalStatus::REVISION_REQUESTED->value,
                ]),
            ],
            'note' => ['nullable', 'string', 'max:1000'],
            'item_ids' => ['nullable', 'array'],
            'item_ids.*' => ['integer', 'min:1'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'status.required' => 'Keputusan approval wajib dipilih.',
            'status.in' => 'Keputusan approval tidak valid.',
            'item_ids.array' => 'Daftar item approval tidak valid.',
            'item_ids.*.integer' => 'Daftar item approval tidak valid.',
        ];
    }
}
