<?php

namespace App\Http\Requests\Services;

use App\Enums\PaymentMethod;
use App\Enums\PaymentType;
use App\Models\Service;
use Illuminate\Auth\Access\Response;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class StorePaymentRequest extends FormRequest
{
    protected $errorBag = 'payment';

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
        $rawType = $this->input('payment_type');
        $rawMethod = $this->input('payment_method');
        $rawNote = $this->input('note');

        $paymentType = ! $this->has('payment_type') || $rawType === null
            ? PaymentType::PAYMENT->value
            : (is_scalar($rawType) ? trim((string) $rawType) : $rawType);

        $paymentMethod = is_scalar($rawMethod) ? trim((string) $rawMethod) : $rawMethod;

        $note = is_scalar($rawNote) && trim((string) $rawNote) !== ''
            ? trim((string) $rawNote)
            : null;

        $this->merge([
            'amount' => $this->normalizeAmount($this->input('amount')),
            'payment_type' => $paymentType,
            'payment_method' => $paymentMethod,
            'note' => $note,
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'amount' => ['required', 'integer', 'min:1'],
            'payment_type' => [
                'required',
                'string',
                Rule::in(array_map(
                    static fn (PaymentType $type): string => $type->value,
                    PaymentType::cases(),
                )),
            ],
            'payment_method' => [
                'required',
                'string',
                Rule::in(array_map(
                    static fn (PaymentMethod $method): string => $method->value,
                    PaymentMethod::cases(),
                )),
            ],
            'note' => ['nullable', 'string', 'max:1000'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'amount.required' => 'Nominal pembayaran wajib diisi.',
            'amount.integer' => 'Nominal pembayaran harus berupa bilangan bulat minimal Rp 1.',
            'amount.min' => 'Nominal pembayaran harus minimal Rp 1.',
            'payment_type.required' => 'Jenis pembayaran wajib dipilih.',
            'payment_type.in' => 'Jenis pembayaran tidak valid.',
            'payment_method.required' => 'Metode pembayaran wajib dipilih.',
            'payment_method.in' => 'Metode pembayaran tidak valid.',
        ];
    }

    private function normalizeAmount(mixed $raw): mixed
    {
        if ($raw === null || is_int($raw)) {
            return $raw;
        }

        if (! is_string($raw)) {
            return $raw;
        }

        $trimmed = trim($raw);
        if ($trimmed === '') {
            return null;
        }

        $withoutPrefix = trim((string) preg_replace('/^rp\s*/i', '', $trimmed));

        if (preg_match('/^-?\d+$/', $withoutPrefix) === 1) {
            return (int) $withoutPrefix;
        }

        if (preg_match('/^\d{1,3}(\.\d{3})+$/', $withoutPrefix) === 1) {
            return (int) str_replace('.', '', $withoutPrefix);
        }

        return $trimmed;
    }
}
