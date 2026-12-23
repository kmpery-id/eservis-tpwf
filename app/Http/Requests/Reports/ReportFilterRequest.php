<?php

namespace App\Http\Requests\Reports;

use App\Services\ServiceStatusService;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ReportFilterRequest extends FormRequest
{
    /**
     * @var string
     */
    protected $redirectRoute = 'reports.index';

    public function authorize(): bool
    {
        return $this->user()?->isKepalaToko() ?? false;
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'dateFrom' => $this->normalizeEmpty($this->query('dateFrom')),
            'dateTo' => $this->normalizeEmpty($this->query('dateTo')),
            'status' => $this->normalizeEmpty($this->query('status')),
            'technicianId' => $this->normalizeEmpty($this->query('technicianId')),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $dateFrom = $this->input('dateFrom');
        $hasValidDateFrom = is_string($dateFrom) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $dateFrom) === 1;

        return [
            'dateFrom' => ['nullable', 'date_format:Y-m-d'],
            'dateTo' => $hasValidDateFrom
                ? ['nullable', 'date_format:Y-m-d', 'after_or_equal:dateFrom']
                : ['nullable', 'date_format:Y-m-d'],
            'status' => ['nullable', 'string', Rule::in(ServiceStatusService::validValues())],
            'technicianId' => ['nullable', 'integer', 'min:1'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'dateFrom.date_format' => 'Tanggal mulai harus berformat YYYY-MM-DD.',
            'dateTo.date_format' => 'Tanggal akhir harus berformat YYYY-MM-DD.',
            'dateTo.after_or_equal' => 'Tanggal akhir tidak boleh sebelum tanggal mulai.',
            'status.in' => 'Status filter tidak valid.',
            'technicianId.integer' => 'Filter teknisi tidak valid.',
            'technicianId.min' => 'Filter teknisi tidak valid.',
        ];
    }

    /**
     * @return array{dateFrom: ?string, dateTo: ?string, status: ?string, technicianId: ?int}
     */
    public function filters(): array
    {
        $validated = $this->validated();

        return [
            'dateFrom' => isset($validated['dateFrom']) ? (string) $validated['dateFrom'] : null,
            'dateTo' => isset($validated['dateTo']) ? (string) $validated['dateTo'] : null,
            'status' => isset($validated['status']) ? (string) $validated['status'] : null,
            'technicianId' => isset($validated['technicianId']) ? (int) $validated['technicianId'] : null,
        ];
    }

    private function normalizeEmpty(mixed $value): mixed
    {
        if (! is_scalar($value)) {
            return null;
        }

        $trimmed = trim((string) $value);

        return $trimmed === '' ? null : $trimmed;
    }
}
