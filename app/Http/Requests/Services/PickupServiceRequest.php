<?php

namespace App\Http\Requests\Services;

use App\Models\Service;
use Illuminate\Auth\Access\Response;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Gate;

class PickupServiceRequest extends FormRequest
{
    protected $errorBag = 'pickup';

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
        $rawNote = $this->input('note');

        $this->merge([
            'note' => is_scalar($rawNote) && trim((string) $rawNote) !== ''
                ? trim((string) $rawNote)
                : null,
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'note' => ['nullable', 'string', 'max:2000'],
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
