<?php

namespace App\Http\Requests\WhatsApp;

use App\Support\Phone;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class UpdateWaSettingsRequest extends FormRequest
{
    protected $errorBag = 'wa_settings';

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
            'auto_send' => ['sometimes', 'boolean'],
            'test_mode' => ['sometimes', 'boolean'],
            'test_number' => ['sometimes', 'nullable', 'string', 'max:30'],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            if (! $this->exists('test_number')) {
                return;
            }

            $raw = trim((string) ($this->input('test_number') ?? ''));
            if ($raw !== '' && ! Phone::isValidIndonesian($raw)) {
                $validator->errors()->add('test_number', 'Nomor uji tidak valid.');
            }
        });
    }

    /**
     * @return array{auto_send?: bool, test_mode?: bool, test_number?: ?string}
     */
    public function settingsPatch(): array
    {
        $patch = [];

        if ($this->exists('auto_send')) {
            $patch['auto_send'] = $this->boolean('auto_send');
        }

        if ($this->exists('test_mode')) {
            $patch['test_mode'] = $this->boolean('test_mode');
        }

        if ($this->exists('test_number')) {
            $raw = trim((string) ($this->input('test_number') ?? ''));
            $patch['test_number'] = $raw !== '' ? $raw : null;
        }

        return $patch;
    }
}
