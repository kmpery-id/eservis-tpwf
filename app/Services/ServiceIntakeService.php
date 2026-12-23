<?php

namespace App\Services;

use App\Enums\ActivityType;
use App\Enums\PaymentMethod;
use App\Enums\PaymentType;
use App\Enums\ServiceStatus;
use App\Enums\WaEventType;
use App\Models\Customer;
use App\Models\Device;
use App\Models\Payment;
use App\Models\Service;
use App\Models\ServiceActivity;
use App\Models\ServiceActivityPhoto;
use App\Models\ServiceStatusHistory;
use App\Models\User;
use App\Services\WhatsApp\WaOutbox;
use App\Services\WhatsApp\WaTemplates;
use App\Support\Phone;
use App\Support\PublicToken;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Throwable;

class ServiceIntakeService
{
    public const string DEFAULT_CONDITION_RECEIVED = 'Diterima sesuai informasi awal pelanggan.';

    /**
     * @var list<string>
     */
    public const array DEVICE_TYPES = [
        'Laptop',
        'Printer',
        'PC',
        'Monitor',
        'Lainnya',
    ];

    /**
     * @var list<string>
     */
    public const array SERVICE_TYPES = [
        'Pemeriksaan',
        'Perbaikan',
        'Instalasi',
        'Maintenance',
        Service::TYPE_WARRANTY_CLAIM,
    ];

    public function __construct(
        private readonly ServiceCodeGenerator $codeGenerator,
        private readonly PhotoStorage $photoStorage,
        private readonly ?WaOutbox $waOutbox = null,
        private readonly ?WaTemplates $waTemplates = null,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     * @param  array<int, UploadedFile>  $photos
     */
    public function create(User $actor, array $data, array $photos): Service
    {
        if (count($photos) < 1) {
            throw ValidationException::withMessages([
                'photos' => 'Minimal satu foto wajib diunggah.',
            ]);
        }

        if (count($photos) > PhotoStorage::MAX_FILES) {
            throw ValidationException::withMessages([
                'photos' => 'Maksimal lima foto kondisi awal.',
            ]);
        }

        $customerData = is_array($data['customer'] ?? null) ? $data['customer'] : [];
        $deviceData = is_array($data['device'] ?? null) ? $data['device'] : [];
        $serviceData = is_array($data['service'] ?? null) ? $data['service'] : [];

        $customerName = trim((string) ($customerData['name'] ?? ''));
        $customerPhone = trim((string) ($customerData['phone'] ?? ''));
        $customerAddress = trim((string) ($customerData['address'] ?? ''));

        if (! Phone::isValidIndonesian($customerPhone)) {
            throw ValidationException::withMessages([
                'customer.phone' => 'Nomor HP harus valid untuk Indonesia.',
            ]);
        }

        $normalizedPhone = Phone::normalize($customerPhone);

        $deviceType = trim((string) ($deviceData['device_type'] ?? ''));
        $brand = trim((string) ($deviceData['brand'] ?? ''));
        $model = trim((string) ($deviceData['model'] ?? ''));
        $serialNumber = trim((string) ($deviceData['serial_number'] ?? ''));
        $deviceNotes = trim((string) ($deviceData['notes'] ?? ''));

        $serviceType = trim((string) ($serviceData['service_type'] ?? ''));
        $complaint = trim((string) ($serviceData['complaint'] ?? ''));
        $conditionReceived = trim((string) ($serviceData['condition_received'] ?? ''));
        if ($conditionReceived === '') {
            $conditionReceived = self::DEFAULT_CONDITION_RECEIVED;
        }

        $accessories = trim((string) ($serviceData['accessories'] ?? ''));
        $estimatedCompletion = trim((string) ($serviceData['estimated_completion'] ?? ''));
        $dpAmount = max(0, (int) ($serviceData['dp_amount'] ?? 0));
        $dpMethodRaw = isset($serviceData['dp_method']) && is_string($serviceData['dp_method'])
            ? trim($serviceData['dp_method'])
            : '';

        $isWarrantyClaim = $serviceType === Service::TYPE_WARRANTY_CLAIM;

        if ($isWarrantyClaim && $dpAmount > 0) {
            throw ValidationException::withMessages([
                'service.dp_amount' => 'Tiket claim garansi tidak memakai DP karena tanpa biaya.',
            ]);
        }

        $dpMethod = null;
        if ($dpAmount > 0) {
            $dpMethod = PaymentMethod::tryFrom($dpMethodRaw);
            if ($dpMethod === null) {
                throw ValidationException::withMessages([
                    'service.dp_method' => 'Metode pembayaran DP wajib diisi jika DP lebih dari 0.',
                ]);
            }
        }

        $technicianId = null;
        if (! $isWarrantyClaim && isset($serviceData['technician_id']) && $serviceData['technician_id'] !== '' && $serviceData['technician_id'] !== null) {
            $technicianId = (int) $serviceData['technician_id'];
            $technicianExists = User::query()
                ->activeTechnicians()
                ->whereKey($technicianId)
                ->exists();

            if (! $technicianExists) {
                throw ValidationException::withMessages([
                    'service.technician_id' => 'Teknisi tidak ditemukan.',
                ]);
            }
        }

        $storedPhotos = $this->photoStorage->storeMany($photos);
        $storedNames = array_column($storedPhotos, 'stored_name');

        try {
            return DB::transaction(function () use (
                $actor,
                $customerName,
                $customerPhone,
                $normalizedPhone,
                $customerAddress,
                $deviceType,
                $brand,
                $model,
                $serialNumber,
                $deviceNotes,
                $serviceType,
                $technicianId,
                $complaint,
                $conditionReceived,
                $accessories,
                $estimatedCompletion,
                $isWarrantyClaim,
                $dpAmount,
                $dpMethod,
                $storedPhotos,
            ): Service {
                /** @var Customer|null $existingCustomer */
                $existingCustomer = Customer::query()
                    ->where('normalized_phone', $normalizedPhone)
                    ->first();

                if ($existingCustomer !== null) {
                    if ($customerAddress !== '') {
                        $existingCustomer->forceFill(['address' => $customerAddress])->save();
                    }
                    $customer = $existingCustomer;
                } else {
                    $customer = Customer::query()->create([
                        'name' => $customerName,
                        'phone' => $customerPhone,
                        'normalized_phone' => $normalizedPhone,
                        'address' => $customerAddress !== '' ? $customerAddress : null,
                    ]);
                }

                $device = Device::query()->create([
                    'customer_id' => $customer->id,
                    'device_type' => $deviceType,
                    'brand' => $brand,
                    'model' => $model,
                    'serial_number' => $serialNumber !== '' ? $serialNumber : null,
                    'notes' => $deviceNotes !== '' ? $deviceNotes : null,
                ]);

                $serviceCode = $this->codeGenerator->next();
                $publicToken = $this->generateUniquePublicToken();

                $service = Service::query()->create([
                    'service_code' => $serviceCode,
                    'public_token' => $publicToken,
                    'customer_id' => $customer->id,
                    'device_id' => $device->id,
                    'service_type' => $serviceType,
                    'technician_id' => $technicianId,
                    'complaint' => $complaint,
                    'condition_received' => $conditionReceived,
                    'accessories' => $accessories !== '' ? $accessories : null,
                    'status' => ServiceStatus::MASUK,
                    'estimated_cost' => 0,
                    'estimated_completion' => $estimatedCompletion !== '' ? $estimatedCompletion : null,
                    'wa_notify' => true,
                    'received_at' => now(),
                    'created_by' => $actor->id,
                ]);

                ServiceStatusHistory::query()->create([
                    'service_id' => $service->id,
                    'status' => ServiceStatus::MASUK,
                    'note' => 'Perangkat diterima dan tiket servis dibuat.',
                    'changed_by' => $actor->id,
                ]);

                $activity = ServiceActivity::query()->create([
                    'service_id' => $service->id,
                    'activity_type' => ActivityType::INTAKE,
                    'note' => 'Foto kondisi awal saat perangkat diterima.',
                    'duration_minutes' => null,
                    'created_by' => $actor->id,
                ]);

                foreach ($storedPhotos as $photo) {
                    ServiceActivityPhoto::query()->create([
                        'activity_id' => $activity->id,
                        'stored_name' => $photo['stored_name'],
                        'original_name' => $photo['original_name'],
                        'mime_type' => $photo['mime_type'],
                        'size_bytes' => $photo['size_bytes'],
                        'public_token' => $photo['public_token'],
                    ]);
                }

                if ($isWarrantyClaim) {
                    $service->forceFill(['status' => ServiceStatus::CLAIM_GARANSI])->save();

                    ServiceStatusHistory::query()->create([
                        'service_id' => $service->id,
                        'status' => ServiceStatus::CLAIM_GARANSI,
                        'note' => 'Tiket claim garansi: perangkat diproses melalui service center resmi.',
                        'changed_by' => $actor->id,
                    ]);
                }

                if ($dpAmount > 0 && $dpMethod !== null) {
                    Payment::query()->create([
                        'service_id' => $service->id,
                        'amount' => $dpAmount,
                        'payment_type' => PaymentType::DP,
                        'payment_method' => $dpMethod,
                        'note' => 'Pembayaran DP saat penerimaan service.',
                        'received_by' => $actor->id,
                        'paid_at' => now(),
                    ]);
                }

                $createdService = $service->refresh();

                if ($createdService->wa_notify) {
                    DB::afterCommit(function () use ($createdService, $normalizedPhone, $actor, $dpAmount, $dpMethod): void {
                        $outbox = $this->waOutbox ?? app(WaOutbox::class);
                        $templates = $this->waTemplates ?? app(WaTemplates::class);

                        $snapshot = $templates->buildSnapshot($createdService, WaEventType::INTAKE, [
                            'dpAmount' => $dpAmount,
                            'dpMethod' => $dpAmount > 0 ? $dpMethod?->value : null,
                        ]);

                        $outbox->enqueueTicketMessage(
                            serviceId: $createdService->id,
                            waNotify: (bool) $createdService->wa_notify,
                            event: WaEventType::INTAKE,
                            recipientPhone: $normalizedPhone,
                            snapshot: $snapshot,
                            createdBy: $actor->id,
                        );
                    });
                }

                return $createdService;
            });
        } catch (Throwable $exception) {
            $this->photoStorage->deleteMany($storedNames);

            throw $exception;
        }
    }

    private function generateUniquePublicToken(): string
    {
        do {
            $token = PublicToken::generate(18);
        } while (Service::query()->where('public_token', $token)->exists());

        return $token;
    }
}
