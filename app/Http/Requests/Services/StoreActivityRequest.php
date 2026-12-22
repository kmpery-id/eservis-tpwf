<?php

namespace App\Http\Requests\Services;

use App\Enums\ServiceStatus;
use App\Models\Service;
use App\Services\ActivityService;
use Illuminate\Auth\Access\Response;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Gate;

class StoreActivityRequest extends FormRequest
{
    protected $errorBag = 'activity';

    public function authorize(): Response|bool
    {
        $user = $this->user();
        $service = $this->route('service');

        if ($user === null || ! $service instanceof Service) {
            return false;
        }

        if ($service->status === ServiceStatus::CLAIM_GARANSI) {
            return Gate::forUser($user)->inspect('operate', $service);
        }

        if (! $user->isTechnician()) {
            return Response::deny('Akses tidak diizinkan.');
        }

        if ($service->technician_id !== $user->id) {
            abort(404, ActivityService::ERROR_NOT_ASSIGNED);
        }

        return Response::allow();
    }

    protected function prepareForValidation(): void
    {
        $rawNote = $this->input('note');
        $rawAmount = $this->input('duration_amount');
        $rawUnit = $this->input('duration_unit');

        $this->merge([
            'note' => is_scalar($rawNote) ? trim((string) $rawNote) : '',
            'duration_amount' => is_scalar($rawAmount) ? trim((string) $rawAmount) : '',
            'duration_unit' => is_scalar($rawUnit) ? strtoupper(trim((string) $rawUnit)) : '',
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'note' => ['nullable', 'string', 'max:2000'],
            'duration_amount' => ['nullable'],
            'duration_unit' => ['nullable', 'string'],
            'photos' => ['nullable'],
        ];
    }

    /**
     * @return array<int, UploadedFile>
     */
    public function photoFiles(): array
    {
        $files = $this->file('photos', []);

        if ($files instanceof UploadedFile) {
            return [$files];
        }

        if (! is_array($files)) {
            return [];
        }

        return array_values(array_filter(
            $files,
            static fn (mixed $file): bool => $file instanceof UploadedFile,
        ));
    }
}
