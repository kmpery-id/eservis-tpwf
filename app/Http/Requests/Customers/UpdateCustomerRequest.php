<?php

namespace App\Http\Requests\Customers;

use App\Support\Phone;
use Closure;
use Illuminate\Foundation\Http\FormRequest;

class UpdateCustomerRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->isOffice() ?? false;
    }

    protected function prepareForValidation(): void
    {
        $address = $this->input('address');

        $this->merge([
            'name' => is_string($this->input('name')) ? trim($this->input('name')) : $this->input('name'),
            'phone' => is_string($this->input('phone')) ? trim($this->input('phone')) : $this->input('phone'),
            'address' => is_string($address) ? (trim($address) !== '' ? trim($address) : null) : $address,
        ]);
    }

    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'min:2', 'max:255'],
            'phone' => [
                'bail',
                'required',
                'string',
                'min:8',
                'max:50',
                function (string $attribute, mixed $value, Closure $fail): void {
                    if (! Phone::isValidIndonesian((string) $value)) {
                        $fail('Nomor HP harus valid untuk Indonesia.');
                    }
                },
            ],
            'address' => ['nullable', 'string'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'name.required' => 'Nama pelanggan wajib diisi.',
            'name.min' => 'Nama pelanggan minimal 2 karakter.',
            'name.max' => 'Nama pelanggan maksimal 255 karakter.',
            'phone.required' => 'Nomor HP wajib diisi.',
            'phone.min' => 'Nomor HP minimal 8 karakter.',
            'phone.max' => 'Nomor HP maksimal 50 karakter.',
        ];
    }
}
