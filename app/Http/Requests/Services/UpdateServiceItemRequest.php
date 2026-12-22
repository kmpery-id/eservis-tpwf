<?php

namespace App\Http\Requests\Services;

use App\Models\ServiceItem;
use Illuminate\Auth\Access\Response;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

class UpdateServiceItemRequest extends FormRequest
{
    protected $errorBag = 'estimate';

    private ?ServiceItem $resolvedItem = null;

    public function authorize(): Response|bool
    {
        $user = $this->user();
        if ($user === null) {
            return false;
        }

        $item = $this->serviceItem();
        if ($item === null || $item->service === null) {
            abort(404, 'Item jasa tidak ditemukan.');
        }

        return Gate::forUser($user)->inspect('operate', $item->service);
    }

    public function serviceItem(): ?ServiceItem
    {
        if ($this->resolvedItem !== null) {
            return $this->resolvedItem;
        }

        $routeParam = $this->route('item');
        if ($routeParam instanceof ServiceItem) {
            $routeParam->loadMissing('service');

            return $this->resolvedItem = $routeParam;
        }

        if (is_scalar($routeParam) && ctype_digit((string) $routeParam)) {
            return $this->resolvedItem = ServiceItem::query()
                ->with('service')
                ->find((int) $routeParam);
        }

        return null;
    }

    protected function prepareForValidation(): void
    {
        $rawName = $this->input('item_name');
        $rawDesc = $this->input('description');

        $description = is_scalar($rawDesc) && trim((string) $rawDesc) !== ''
            ? trim((string) $rawDesc)
            : null;

        $this->merge([
            'item_name' => is_scalar($rawName) ? trim((string) $rawName) : '',
            'description' => $description,
            'unit_price' => $this->normalizeUnitPrice($this->input('unit_price')),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'item_name' => ['required', 'string', 'min:2', 'max:255'],
            'description' => ['nullable', 'string', 'max:1000'],
            'qty' => ['required', 'integer', 'min:1'],
            'unit_price' => ['required', 'integer', 'min:0'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'item_name.required' => 'Nama item wajib diisi minimal 2 karakter.',
            'item_name.min' => 'Nama item wajib diisi minimal 2 karakter.',
            'qty.required' => 'Jumlah minimal 1.',
            'qty.integer' => 'Jumlah minimal 1.',
            'qty.min' => 'Jumlah minimal 1.',
            'unit_price.required' => 'Biaya jasa wajib memiliki unit price.',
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
