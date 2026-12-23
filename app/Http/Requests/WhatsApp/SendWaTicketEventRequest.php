<?php

namespace App\Http\Requests\WhatsApp;

use App\Enums\WaEventType;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class SendWaTicketEventRequest extends FormRequest
{
    protected $errorBag = 'wa_ticket';

    public function authorize(): bool
    {
        return (bool) $this->user()?->isOffice();
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'event' => ['required', 'string', Rule::in([
                WaEventType::INTAKE->value,
                WaEventType::READY_FOR_PICKUP->value,
                WaEventType::PICKUP->value,
            ])],
        ];
    }
}
