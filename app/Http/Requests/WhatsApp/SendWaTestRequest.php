<?php

namespace App\Http\Requests\WhatsApp;

use App\Support\Phone;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class SendWaTestRequest extends FormRequest
{
    protected $errorBag = 'wa_test';

    public function authorize(): bool
    {
        return (bool) $this->user()?->isKepalaToko();
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'phone' => ['required', 'string', 'min:8', 'max:30'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'phone.required' => 'Nomor tujuan wajib diisi.',
            'phone.min' => 'Nomor tujuan tidak valid.',
            'phone.max' => 'Nomor tujuan tidak valid.',
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            $raw = trim((string) ($this->input('phone') ?? ''));
            if ($raw !== '' && ! Phone::isValidIndonesian($raw)) {
                $validator->errors()->add('phone', 'Nomor tujuan tidak valid.');
            }
        });
    }
}
