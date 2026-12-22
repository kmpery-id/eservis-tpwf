<?php

namespace App\Http\Requests\Services;

use App\Enums\PaymentMethod;
use App\Models\Service;
use App\Models\User;
use App\Services\PhotoStorage;
use App\Services\ServiceIntakeService;
use App\Support\Phone;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class StoreServiceIntakeRequest extends FormRequest
{
    protected $redirectRoute = 'services.create';

    public function authorize(): bool
    {
        return $this->user()?->isOffice() ?? false;
    }

    protected function prepareForValidation(): void
    {
        $customer = is_array($this->input('customer')) ? $this->input('customer') : [];
        $device = is_array($this->input('device')) ? $this->input('device') : [];
        $service = is_array($this->input('service')) ? $this->input('service') : [];

        $serviceType = $this->trimString($service['service_type'] ?? null);
        $isWarrantyClaim = $serviceType === Service::TYPE_WARRANTY_CLAIM;

        $technicianId = $isWarrantyClaim
            ? null
            : $this->nullableTrimString($service['technician_id'] ?? null);

        $dpAmountRaw = $service['dp_amount'] ?? null;
        $dpAmount = ($dpAmountRaw === null || $dpAmountRaw === '') ? 0 : $dpAmountRaw;

        $this->merge([
            'customer' => [
                'phone' => $this->trimString($customer['phone'] ?? null),
                'name' => $this->trimString($customer['name'] ?? null),
                'address' => $this->nullableTrimString($customer['address'] ?? null),
            ],
            'device' => [
                'device_type' => $this->trimString($device['device_type'] ?? null),
                'brand' => $this->trimString($device['brand'] ?? null),
                'model' => $this->trimString($device['model'] ?? null),
                'serial_number' => $this->trimString($device['serial_number'] ?? null),
                'notes' => $this->trimString($device['notes'] ?? null),
            ],
            'service' => [
                'service_type' => $serviceType,
                'technician_id' => $technicianId,
                'complaint' => $this->trimString($service['complaint'] ?? null),
                'accessories' => $this->trimString($service['accessories'] ?? null),
                'estimated_completion' => $this->nullableTrimString($service['estimated_completion'] ?? null),
                'estimated_cost' => $service['estimated_cost'] ?? 0,
                'dp_amount' => $dpAmount,
                'dp_method' => $this->nullableTrimString($service['dp_method'] ?? null),
            ],
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $paymentMethods = array_map(
            fn (PaymentMethod $method): string => $method->value,
            PaymentMethod::cases(),
        );

        return [
            'customer' => ['required', 'array'],
            'customer.phone' => ['required', 'string', 'max:50'],
            'customer.name' => ['required', 'string', 'min:2', 'max:255'],
            'customer.address' => ['nullable', 'string', 'max:1000'],

            'device' => ['required', 'array'],
            'device.device_type' => ['required', 'string', Rule::in(ServiceIntakeService::DEVICE_TYPES)],
            'device.brand' => ['required', 'string', 'min:1', 'max:255'],
            'device.model' => ['required', 'string', 'min:1', 'max:255'],
            'device.serial_number' => ['required', 'string', 'min:1', 'max:255'],
            'device.notes' => ['required', 'string', 'min:1', 'max:1000'],

            'service' => ['required', 'array'],
            'service.service_type' => ['required', 'string', Rule::in(ServiceIntakeService::SERVICE_TYPES)],
            'service.technician_id' => ['nullable', 'integer'],
            'service.complaint' => ['required', 'string', 'min:3', 'max:5000'],
            'service.accessories' => ['required', 'string', 'min:1', 'max:1000'],
            'service.estimated_completion' => ['nullable', 'date_format:Y-m-d'],
            'service.estimated_cost' => ['nullable', 'integer', 'min:0'],
            'service.dp_amount' => ['nullable', 'integer', 'min:0'],
            'service.dp_method' => ['nullable', 'string', Rule::in($paymentMethods)],

            'photos' => ['required', 'array', 'min:1', 'max:'.PhotoStorage::MAX_FILES],
            'photos.*' => [
                function (string $attribute, mixed $value, Closure $fail): void {
                    if (! $value instanceof UploadedFile || ! $value->isValid()) {
                        $fail('File foto tidak valid.');

                        return;
                    }

                    $size = $value->getSize();
                    if ($size === false || $size <= 0) {
                        $fail('File foto kosong.');

                        return;
                    }

                    $mime = (string) $value->getMimeType();
                    if (! array_key_exists($mime, PhotoStorage::ALLOWED_MIME_TYPES)) {
                        $fail('Foto harus berformat JPG, PNG, atau WebP.');

                        return;
                    }

                    if ($size > PhotoStorage::MAX_SIZE_BYTES) {
                        $fail('Ukuran setiap foto maksimal 5 MB.');
                    }
                },
            ],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'customer.phone.required' => 'Nomor telepon pelanggan wajib diisi.',
            'customer.name.required' => 'Nama pelanggan wajib diisi.',
            'customer.name.min' => 'Nama pelanggan minimal 2 karakter.',

            'device.device_type.required' => 'Pilih jenis perangkat.',
            'device.device_type.in' => 'Pilih jenis perangkat.',
            'device.brand.required' => 'Merk perangkat wajib diisi.',
            'device.model.required' => 'Model perangkat wajib diisi.',
            'device.serial_number.required' => 'Serial number wajib diisi.',
            'device.notes.required' => 'Informasi masa garansi wajib diisi.',

            'service.service_type.required' => 'Pilih jenis servis.',
            'service.service_type.in' => 'Pilih jenis servis.',
            'service.technician_id.integer' => 'Teknisi tidak ditemukan.',
            'service.complaint.required' => 'Deskripsi masalah wajib diisi.',
            'service.complaint.min' => 'Deskripsi masalah minimal 3 karakter.',
            'service.accessories.required' => 'Kelengkapan perangkat wajib diisi.',
            'service.estimated_completion.date_format' => 'Format estimasi selesai tidak valid.',
            'service.dp_amount.integer' => 'Jumlah DP harus berupa angka bulat.',
            'service.dp_amount.min' => 'Jumlah DP minimal 0.',
            'service.dp_method.in' => 'Metode pembayaran DP tidak valid.',

            'photos.required' => 'Minimal satu foto wajib diunggah.',
            'photos.array' => 'Minimal satu foto wajib diunggah.',
            'photos.min' => 'Minimal satu foto wajib diunggah.',
            'photos.max' => 'Maksimal lima foto kondisi awal.',
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            $phone = (string) $this->input('customer.phone', '');
            if ($phone !== '' && ! $validator->errors()->has('customer.phone') && ! Phone::isValidIndonesian($phone)) {
                $validator->errors()->add('customer.phone', 'Nomor HP harus valid untuk Indonesia.');
            }

            $serviceType = (string) $this->input('service.service_type', '');
            $isWarrantyClaim = $serviceType === Service::TYPE_WARRANTY_CLAIM;
            $dpAmount = (int) $this->input('service.dp_amount', 0);
            $dpMethod = $this->input('service.dp_method');

            if ($isWarrantyClaim && $dpAmount > 0 && ! $validator->errors()->has('service.dp_amount')) {
                $validator->errors()->add(
                    'service.dp_amount',
                    'Tiket claim garansi tidak memakai DP karena tanpa biaya.',
                );
            }

            if (! $isWarrantyClaim && $dpAmount > 0 && ($dpMethod === null || $dpMethod === '') && ! $validator->errors()->has('service.dp_method')) {
                $validator->errors()->add(
                    'service.dp_method',
                    'Metode pembayaran DP wajib diisi jika DP lebih dari 0.',
                );
            }

            $technicianId = $this->input('service.technician_id');
            if (! $isWarrantyClaim && $technicianId !== null && ! $validator->errors()->has('service.technician_id')) {
                $exists = User::query()
                    ->activeTechnicians()
                    ->whereKey((int) $technicianId)
                    ->exists();

                if (! $exists) {
                    $validator->errors()->add('service.technician_id', 'Teknisi tidak ditemukan.');
                }
            }
        });
    }

    /**
     * @return array<string, mixed>
     */
    public function validatedPayload(): array
    {
        $validated = $this->validated();

        return [
            'customer' => $validated['customer'],
            'device' => $validated['device'],
            'service' => array_merge($validated['service'], [
                'condition_received' => ServiceIntakeService::DEFAULT_CONDITION_RECEIVED,
                'estimated_cost' => 0,
            ]),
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
            fn (mixed $file): bool => $file instanceof UploadedFile,
        ));
    }

    private function trimString(mixed $value): string
    {
        return is_scalar($value) ? trim((string) $value) : '';
    }

    private function nullableTrimString(mixed $value): ?string
    {
        $trimmed = $this->trimString($value);

        return $trimmed !== '' ? $trimmed : null;
    }
}
