<?php

namespace App\Http\Requests\WhatsApp;

use Illuminate\Foundation\Http\FormRequest;

class SendWaContactRequest extends FormRequest
{
    protected $errorBag = 'wa_contact';

    public function authorize(): bool
    {
        return (bool) $this->user()?->isOffice();
    }

    protected function prepareForValidation(): void
    {
        if (is_string($this->input('text'))) {
            $this->merge(['text' => trim($this->input('text'))]);
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'text' => ['required', 'string', 'min:5', 'max:4000'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'text.required' => 'Isi pesan terlalu pendek.',
            'text.min' => 'Isi pesan terlalu pendek.',
            'text.max' => 'Isi pesan maksimal 4000 karakter.',
        ];
    }
}
