<?php

namespace App\Http\Requests\Services;

use App\Enums\ItemType;
use App\Models\Service;
use Illuminate\Auth\Access\Response;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class StoreServiceItemRequest extends FormRequest
{
    protected $errorBag = 'estimate';

    public function authorize(): Response|bool
    {
        $user = $this->user();
        $service = $this->route('service');

        if ($user === null || ! $service instanceof Service) {
            return false;
        }

        if ($user->isTechnician()) {
            return Response::deny('Teknisi hanya menangani diagnosis dan progress pengerjaan.');
        }

        return Gate::forUser($user)->inspect('operate', $service);
    }

    protected function prepareForValidation(): void
    {
        $rawType = $this->input('item_type');
        $rawName = $this->input('item_name');
        $rawDesc = $this->input('description');
        $rawDiagnosisId = $this->input('diagnosis_id');

        $description = is_scalar($rawDesc) && trim((string) $rawDesc) !== ''
            ? trim((string) $rawDesc)
            : null;

        $diagnosisId = is_scalar($rawDiagnosisId) && trim((string) $rawDiagnosisId) !== ''
            ? trim((string) $rawDiagnosisId)
            : null;

        $this->merge([
            'item_type' => is_scalar($rawType) ? trim((string) $rawType) : '',
            'item_name' => is_scalar($rawName) ? trim((string) $rawName) : '',
            'description' => $description,
            'diagnosis_id' => $diagnosisId,
            'unit_price' => $this->normalizeUnitPrice($this->input('unit_price')),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'diagnosis_id' => ['nullable', 'integer'],
            'item_type' => [
                'required',
                'string',
                Rule::in([ItemType::COMPONENT->value, ItemType::SERVICE->value]),
            ],
            'item_name' => ['required', 'string', 'min:2', 'max:255'],
            'description' => ['nullable', 'string', 'max:1000'],
            'qty' => ['required', 'integer', 'min:1'],
            'unit_price' => ['nullable', 'integer', 'min:0'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'item_type.required' => 'Jenis item estimasi wajib dipilih.',
            'item_type.in' => 'Jenis item estimasi tidak valid.',
            'item_name.required' => 'Nama item wajib diisi minimal 2 karakter.',
            'item_name.min' => 'Nama item wajib diisi minimal 2 karakter.',
            'qty.required' => 'Jumlah minimal 1.',
            'qty.integer' => 'Jumlah minimal 1.',
            'qty.min' => 'Jumlah minimal 1.',
            'unit_price.integer' => 'Harga jasa harus berupa angka bulat.',
            'unit_price.min' => 'Harga jasa tidak boleh negatif.',
        ];
    }

    private function normalizeUnitPrice(mixed $raw): mixed
    {
        if ($raw === null) {
            return null;
        }

        if (is_int($raw)) {
            return $raw;
        }

        if (! is_scalar($raw)) {
            return $raw;
        }

        $trimmed = trim((string) $raw);
        if ($trimmed === '') {
            return null;
        }

        $withoutPrefix = (string) preg_replace('/^rp\s*/i', '', $trimmed);
        $cleaned = str_replace(['.', ',', ' '], '', $withoutPrefix);

        if (preg_match('/^-?\d+$/', $cleaned) === 1) {
            return (int) $cleaned;
        }

        return $trimmed;
    }
}
