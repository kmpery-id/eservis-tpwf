<?php

namespace App\Http\Requests\Devices;

use Illuminate\Foundation\Http\FormRequest;

class UpdateDeviceRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->isOffice() ?? false;
    }

    protected function prepareForValidation(): void
    {
        $customerId = $this->input('customer_id');
        $serialNumber = $this->input('serial_number');
        $notes = $this->input('notes');

        $this->merge([
            'customer_id' => is_string($customerId) && trim($customerId) === '' ? null : $customerId,
            'device_type' => is_string($this->input('device_type')) ? trim($this->input('device_type')) : $this->input('device_type'),
            'brand' => is_string($this->input('brand')) ? trim($this->input('brand')) : $this->input('brand'),
            'model' => is_string($this->input('model')) ? trim($this->input('model')) : $this->input('model'),
            'serial_number' => is_string($serialNumber) ? (trim($serialNumber) !== '' ? trim($serialNumber) : null) : $serialNumber,
            'notes' => is_string($notes) ? (trim($notes) !== '' ? trim($notes) : null) : $notes,
        ]);
    }

    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            'customer_id' => ['required', 'integer', 'exists:customers,id'],
            'device_type' => ['required', 'string', 'min:2', 'max:100'],
            'brand' => ['required', 'string', 'min:1', 'max:100'],
            'model' => ['required', 'string', 'min:1', 'max:150'],
            'serial_number' => ['nullable', 'string', 'max:150'],
            'notes' => ['nullable', 'string'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'customer_id.required' => 'Pelanggan, jenis perangkat, merk, dan model wajib diisi.',
            'customer_id.integer' => 'Pelanggan tidak valid.',
            'customer_id.exists' => 'Pelanggan tidak ditemukan.',
            'device_type.required' => 'Pelanggan, jenis perangkat, merk, dan model wajib diisi.',
            'device_type.min' => 'Jenis perangkat minimal 2 karakter.',
            'device_type.max' => 'Jenis perangkat maksimal 100 karakter.',
            'brand.required' => 'Pelanggan, jenis perangkat, merk, dan model wajib diisi.',
            'brand.min' => 'Pelanggan, jenis perangkat, merk, dan model wajib diisi.',
            'brand.max' => 'Merk perangkat maksimal 100 karakter.',
            'model.required' => 'Pelanggan, jenis perangkat, merk, dan model wajib diisi.',
            'model.min' => 'Pelanggan, jenis perangkat, merk, dan model wajib diisi.',
            'model.max' => 'Model perangkat maksimal 150 karakter.',
            'serial_number.max' => 'Serial number maksimal 150 karakter.',
        ];
    }
}
