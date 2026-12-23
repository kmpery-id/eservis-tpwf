<?php

namespace App\Services;

use App\Enums\ActivityType;
use App\Enums\ApprovalStatus;
use App\Enums\ItemType;
use App\Enums\ServiceStatus;
use App\Enums\WaEventType;
use App\Models\Service;
use App\Models\ServiceActivity;
use App\Models\ServiceActivityPhoto;
use App\Models\User;
use App\Services\WhatsApp\WaOutbox;
use App\Services\WhatsApp\WaTemplates;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Throwable;

class ProgressService
{
    public const string ERROR_CLAIM_OFFICE_ONLY = 'Tiket claim garansi dilanjutkan oleh Admin Service atau Kepala Toko.';

    public const string ERROR_CLAIM_INVALID_TARGET = 'Tiket claim garansi hanya dapat ditandai selesai atau dibatalkan.';

    public const string ERROR_CLAIM_NEEDS_ACTIVITY = 'Catat minimal satu aktivitas claim garansi (mis. dikirim/kembali dari service center) sebelum menandai selesai.';

    public const string ERROR_TERMINAL = 'Status tiket yang sudah selesai atau ditutup tidak dapat diubah.';

    public const string ERROR_WAIT_ONLY_FROM_PROSES = 'Status Menunggu Komponen hanya dapat dipilih saat service sedang diproses.';

    public const string ERROR_WAIT_DURATION_REQUIRED = 'Durasi menunggu komponen wajib diisi.';

    public const string ERROR_TECH_PROGRESS_ONLY = 'Teknisi hanya boleh memperbarui progress pekerjaan.';

    public const string ERROR_TECH_DONE_NO_ACTION = 'Tiket selesai tidak memiliki action teknis lanjutan.';

    public const string ERROR_TECH_NEEDS_APPROVAL = 'Progress hanya dapat diperbarui setelah pelanggan menyetujui pengerjaan.';

    public const string ERROR_TECH_FINISH_NEEDS_ACTIVITY = 'Tambahkan minimal satu Aktivitas Pengerjaan dengan foto sebelum menandai service selesai.';

    public const string ERROR_READY_ONLY_FROM_SELESAI_MANUAL = 'Service hanya bisa ditandai siap diambil setelah pekerjaan teknis selesai.';

    public const string ERROR_PICKUP_USE_ACTION = 'Gunakan action Serahkan Perangkat agar validasi pembayaran dan timestamp konsisten.';

    public const string ERROR_INVALID_MANUAL_STATUS = 'Status tujuan tidak valid untuk perubahan manual.';

    public const string ERROR_READY_ENDPOINT_STATUS = 'Service hanya dapat ditandai siap diambil setelah status SELESAI.';

    public const string ERROR_PICKUP_STATUS = 'Perangkat hanya dapat diserahkan dari status MENUNGGU_DIAMBIL.';

    public const string ERROR_PICKUP_UNPAID = 'Perangkat belum dapat diserahkan karena pembayaran jasa belum lunas.';

    public const string DEFAULT_CLAIM_DONE_NOTE = 'Perangkat kembali dari service center; claim garansi selesai.';

    public const string DEFAULT_CLAIM_CANCEL_NOTE = 'Tiket claim garansi dibatalkan.';

    public const string DEFAULT_STATUS_NOTE = 'Status service diperbarui.';

    public const string DEFAULT_READY_NOTE = 'Perangkat siap diambil pelanggan.';

    public const string DEFAULT_PICKUP_HISTORY_NOTE = 'Perangkat telah diserahkan kepada pelanggan.';

    public const string DEFAULT_PICKUP_ACTIVITY_NOTE = 'Foto bukti penyerahan perangkat kepada pelanggan.';

    /**
     * Status manual yang boleh dipilih peran kantor pada tiket non-claim.
     *
     * @var list<ServiceStatus>
     */
    public const array OFFICE_MANUAL_STATUSES = [
        ServiceStatus::DIBATALKAN,
        ServiceStatus::DITOLAK_PELANGGAN,
    ];

    /**
     * Status progres yang boleh dipilih teknisi ditugaskan.
     *
     * @var list<ServiceStatus>
     */
    public const array TECHNICIAN_ALLOWED_STATUSES = [
        ServiceStatus::PROSES,
        ServiceStatus::MENUNGGU_SPAREPART,
        ServiceStatus::SELESAI,
    ];

    public function __construct(
        private readonly ServiceStatusService $statusService,
        private readonly PhotoStorage $photoStorage,
        private readonly ?WaOutbox $waOutbox = null,
        private readonly ?WaTemplates $waTemplates = null,
    ) {}

    /**
     * Pembaruan status oleh Teknisi ditugaskan atau peran kantor (pemilik/Kepala Toko)
     * di dalam transaksi dengan lockForUpdate pada baris tiket.
     *
     * @param  array<string, mixed>  $data
     *
     * @throws AuthorizationException
     * @throws NotFoundHttpException
     * @throws ValidationException
     */
    public function updateStatus(Service $service, User $actor, array $data): Service
    {
        return DB::transaction(function () use ($service, $actor, $data): Service {
            $freshService = Service::query()->lockForUpdate()->find($service->id);
            if ($freshService === null) {
                throw new NotFoundHttpException('Service tidak ditemukan.');
            }

            $targetStatus = $this->parseTargetStatus($data['status'] ?? null);
            $note = $this->normalizeOptional($data['note'] ?? null);

            if ($freshService->status === ServiceStatus::CLAIM_GARANSI) {
                return $this->handleClaimStatusUpdate($freshService, $actor, $targetStatus, $note);
            }

            if ($actor->isOffice()) {
                $this->ensureOfficeOperator($actor, $freshService);

                return $this->handleOfficeStatusUpdate($freshService, $actor, $targetStatus, $note, $data);
            }

            if ($freshService->technician_id !== $actor->id) {
                throw new NotFoundHttpException(ActivityService::ERROR_NOT_ASSIGNED);
            }

            return $this->handleTechnicianStatusUpdate($freshService, $actor, $targetStatus, $note, $data);
        });
    }

    /**
     * Tandai perangkat siap diambil: SELESAI -> MENUNGGU_DIAMBIL (peran kantor pemilik/Kepala Toko).
     *
     * @throws AuthorizationException
     * @throws NotFoundHttpException
     * @throws ValidationException
     */
    public function markReadyForPickup(Service $service, User $actor): Service
    {
        return DB::transaction(function () use ($service, $actor): Service {
            $freshService = Service::query()->lockForUpdate()->find($service->id);
            if ($freshService === null) {
                throw new NotFoundHttpException('Service tidak ditemukan.');
            }

            $this->ensureOfficeOperator($actor, $freshService);

            if ($freshService->status !== ServiceStatus::SELESAI) {
                throw ValidationException::withMessages([
                    'status' => self::ERROR_READY_ENDPOINT_STATUS,
                ])->errorBag('status');
            }

            $updated = $this->statusService->transition(
                service: $freshService,
                toStatus: ServiceStatus::MENUNGGU_DIAMBIL,
                note: self::DEFAULT_READY_NOTE,
                actor: $actor,
            )->refresh();

            if ($updated->wa_notify) {
                DB::afterCommit(function () use ($updated, $actor): void {
                    $updated->loadMissing(['customer', 'device', 'payments', 'items']);
                    $phone = (string) ($updated->customer?->normalized_phone ?: $updated->customer?->phone ?: '');
                    if ($phone === '') {
                        return;
                    }

                    $outbox = $this->waOutbox ?? app(WaOutbox::class);
                    $templates = $this->waTemplates ?? app(WaTemplates::class);

                    $outbox->enqueueTicketMessage(
                        serviceId: $updated->id,
                        waNotify: (bool) $updated->wa_notify,
                        event: WaEventType::READY_FOR_PICKUP,
                        recipientPhone: $phone,
                        snapshot: $templates->buildSnapshot($updated, WaEventType::READY_FOR_PICKUP),
                        createdBy: $actor->id,
                    );
                });
            }

            return $updated;
        });
    }

    /**
     * Serahkan perangkat kepada pelanggan: MENUNGGU_DIAMBIL -> DIAMBIL (wajib lunas bila ada biaya,
     * wajib foto bukti ≥1, simpan aktivitas HANDOVER + foto + picked_up_at) secara atomik dalam kunci.
     *
     * @param  array<int, UploadedFile>  $photos
     *
     * @throws AuthorizationException
     * @throws NotFoundHttpException
     * @throws ValidationException
     */
    public function pickup(Service $service, User $actor, ?string $note, array $photos): Service
    {
        /** @var array<int, string> $storedNames */
        $storedNames = [];

        try {
            return DB::transaction(function () use ($service, $actor, $note, $photos, &$storedNames): Service {
                $freshService = Service::query()->lockForUpdate()->find($service->id);
                if ($freshService === null) {
                    throw new NotFoundHttpException('Service tidak ditemukan.');
                }

                $this->ensureOfficeOperator($actor, $freshService);

                if ($freshService->status !== ServiceStatus::MENUNGGU_DIAMBIL) {
                    throw ValidationException::withMessages([
                        'pickup' => self::ERROR_PICKUP_STATUS,
                    ])->errorBag('pickup');
                }

                $summary = $this->lockedFinancialSummary($freshService);
                if ($summary->serviceCost > 0 && $summary->paymentStatus !== FinancialSummary::STATUS_LUNAS) {
                    throw ValidationException::withMessages([
                        'pickup' => self::ERROR_PICKUP_UNPAID,
                    ])->errorBag('pickup');
                }

                $storedPhotos = $this->storePickupPhotos($photos);
                $storedNames = array_column($storedPhotos, 'stored_name');

                $activityNote = $this->normalizeOptional($note) ?? self::DEFAULT_PICKUP_ACTIVITY_NOTE;

                $this->statusService->transition(
                    service: $freshService,
                    toStatus: ServiceStatus::DIAMBIL,
                    note: self::DEFAULT_PICKUP_HISTORY_NOTE,
                    actor: $actor,
                    attributes: [
                        'picked_up_at' => now(),
                    ],
                );

                $activity = ServiceActivity::query()->create([
                    'service_id' => $freshService->id,
                    'activity_type' => ActivityType::HANDOVER,
                    'note' => $activityNote,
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

                $updated = $freshService->refresh();

                if ($updated->wa_notify) {
                    DB::afterCommit(function () use ($updated, $actor): void {
                        $updated->loadMissing(['customer', 'device']);
                        $phone = (string) ($updated->customer?->normalized_phone ?: $updated->customer?->phone ?: '');
                        if ($phone === '') {
                            return;
                        }

                        $outbox = $this->waOutbox ?? app(WaOutbox::class);
                        $templates = $this->waTemplates ?? app(WaTemplates::class);

                        $outbox->enqueueTicketMessage(
                            serviceId: $updated->id,
                            waNotify: (bool) $updated->wa_notify,
                            event: WaEventType::PICKUP,
                            recipientPhone: $phone,
                            snapshot: $templates->buildSnapshot($updated, WaEventType::PICKUP),
                            createdBy: $actor->id,
                        );
                    });
                }

                return $updated;
            });
        } catch (Throwable $exception) {
            if ($storedNames !== []) {
                $this->photoStorage->deleteMany($storedNames);
            }

            throw $exception;
        }
    }

    private function handleClaimStatusUpdate(
        Service $freshService,
        User $actor,
        ServiceStatus $targetStatus,
        ?string $note,
    ): Service {
        if (! $actor->isOffice()) {
            throw new AuthorizationException(self::ERROR_CLAIM_OFFICE_ONLY);
        }

        $this->ensureOfficeOperator($actor, $freshService);

        if (! in_array($targetStatus, [ServiceStatus::SELESAI, ServiceStatus::DIBATALKAN], true)) {
            throw ValidationException::withMessages([
                'status' => self::ERROR_CLAIM_INVALID_TARGET,
            ])->errorBag('status');
        }

        if ($targetStatus === ServiceStatus::SELESAI && $this->lockedWorkActivityCount($freshService->id) < 1) {
            throw ValidationException::withMessages([
                'status' => self::ERROR_CLAIM_NEEDS_ACTIVITY,
            ])->errorBag('status');
        }

        $resolvedNote = $note ?? (
            $targetStatus === ServiceStatus::SELESAI
                ? self::DEFAULT_CLAIM_DONE_NOTE
                : self::DEFAULT_CLAIM_CANCEL_NOTE
        );

        return $this->statusService->transition(
            service: $freshService,
            toStatus: $targetStatus,
            note: $resolvedNote,
            actor: $actor,
        )->refresh();
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function handleOfficeStatusUpdate(
        Service $freshService,
        User $actor,
        ServiceStatus $targetStatus,
        ?string $note,
        array $data,
    ): Service {
        if ($targetStatus === ServiceStatus::DIAMBIL) {
            throw ValidationException::withMessages([
                'status' => self::ERROR_PICKUP_USE_ACTION,
            ])->errorBag('status');
        }

        if ($targetStatus === ServiceStatus::MENUNGGU_DIAMBIL) {
            if ($freshService->status === ServiceStatus::SELESAI) {
                return $this->statusService->transition(
                    service: $freshService,
                    toStatus: ServiceStatus::MENUNGGU_DIAMBIL,
                    note: $note ?? self::DEFAULT_STATUS_NOTE,
                    actor: $actor,
                )->refresh();
            }

            if (ServiceStatusService::isTerminal($freshService->status)) {
                throw ValidationException::withMessages([
                    'status' => self::ERROR_TERMINAL,
                ])->errorBag('status');
            }

            throw ValidationException::withMessages([
                'status' => self::ERROR_READY_ONLY_FROM_SELESAI_MANUAL,
            ])->errorBag('status');
        }

        if (ServiceStatusService::isTerminal($freshService->status)) {
            throw ValidationException::withMessages([
                'status' => self::ERROR_TERMINAL,
            ])->errorBag('status');
        }

        // Keputusan D-15: peran kantor hanya boleh DIBATALKAN, DITOLAK_PELANGGAN,
        // MENUNGGU_DIAMBIL (dari SELESAI, sudah ditangani di atas), atau MENUNGGU_SPAREPART (dari PROSES).
        $allowedNonTerminalTargets = [
            ServiceStatus::DIBATALKAN,
            ServiceStatus::DITOLAK_PELANGGAN,
            ServiceStatus::MENUNGGU_SPAREPART,
        ];

        if (! in_array($targetStatus, $allowedNonTerminalTargets, true)) {
            throw ValidationException::withMessages([
                'status' => self::ERROR_INVALID_MANUAL_STATUS,
            ])->errorBag('status');
        }

        $durationMinutes = null;
        if ($targetStatus === ServiceStatus::MENUNGGU_SPAREPART) {
            [$note, $durationMinutes] = $this->validateComponentWait($freshService, $note, $data);
        }

        return $this->statusService->transition(
            service: $freshService,
            toStatus: $targetStatus,
            note: $note ?? self::DEFAULT_STATUS_NOTE,
            actor: $actor,
            durationMinutes: $durationMinutes,
        )->refresh();
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function handleTechnicianStatusUpdate(
        Service $freshService,
        User $actor,
        ServiceStatus $targetStatus,
        ?string $note,
        array $data,
    ): Service {
        if (! in_array($targetStatus, self::TECHNICIAN_ALLOWED_STATUSES, true)) {
            throw new AuthorizationException(self::ERROR_TECH_PROGRESS_ONLY);
        }

        if ($freshService->status === ServiceStatus::SELESAI) {
            throw ValidationException::withMessages([
                'status' => self::ERROR_TECH_DONE_NO_ACTION,
            ])->errorBag('status');
        }

        if (ServiceStatusService::isTerminal($freshService->status)) {
            throw ValidationException::withMessages([
                'status' => self::ERROR_TERMINAL,
            ])->errorBag('status');
        }

        $durationMinutes = null;
        if ($targetStatus === ServiceStatus::MENUNGGU_SPAREPART) {
            [$note, $durationMinutes] = $this->validateComponentWait($freshService, $note, $data);
        }

        if (! in_array($freshService->status, [ServiceStatus::PROSES, ServiceStatus::MENUNGGU_SPAREPART], true)) {
            throw ValidationException::withMessages([
                'status' => self::ERROR_TECH_NEEDS_APPROVAL,
            ])->errorBag('status');
        }

        if ($targetStatus === ServiceStatus::SELESAI && $this->lockedWorkActivityCount($freshService->id) < 1) {
            throw ValidationException::withMessages([
                'status' => self::ERROR_TECH_FINISH_NEEDS_ACTIVITY,
            ])->errorBag('status');
        }

        return $this->statusService->transition(
            service: $freshService,
            toStatus: $targetStatus,
            note: $note ?? self::DEFAULT_STATUS_NOTE,
            actor: $actor,
            durationMinutes: $durationMinutes,
        )->refresh();
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array{0: string, 1: int}
     */
    private function validateComponentWait(Service $freshService, ?string $note, array $data): array
    {
        if ($freshService->status !== ServiceStatus::PROSES) {
            throw ValidationException::withMessages([
                'status' => self::ERROR_WAIT_ONLY_FROM_PROSES,
            ])->errorBag('status');
        }

        $rawAmount = $data['duration_amount'] ?? null;
        $rawUnit = $data['duration_unit'] ?? null;

        $amountMissing = $rawAmount === null || (is_string($rawAmount) && trim($rawAmount) === '');
        $unitMissing = $rawUnit === null || (is_string($rawUnit) && trim($rawUnit) === '');

        if ($amountMissing || $unitMissing) {
            throw ValidationException::withMessages([
                'duration_amount' => self::ERROR_WAIT_DURATION_REQUIRED,
            ])->errorBag('status');
        }

        $amount = $this->parseInteger($rawAmount);
        if ($amount === null || $amount < 1 || $amount > 10000) {
            throw ValidationException::withMessages([
                'duration_amount' => 'Durasi menunggu komponen harus berupa bilangan bulat antara 1 sampai 10000.',
            ])->errorBag('status');
        }

        $unit = is_scalar($rawUnit) ? strtoupper(trim((string) $rawUnit)) : '';
        $multiplier = ActivityService::DURATION_UNIT_MULTIPLIERS[$unit] ?? null;
        if ($multiplier === null) {
            throw ValidationException::withMessages([
                'duration_unit' => 'Satuan durasi tidak valid.',
            ])->errorBag('status');
        }

        if ($note === null || mb_strlen($note) < 3) {
            throw ValidationException::withMessages([
                'note' => 'Komponen atau alasan menunggu wajib diisi minimal 3 karakter.',
            ])->errorBag('status');
        }

        return [$note, $amount * $multiplier];
    }

    private function ensureOfficeOperator(User $actor, Service $freshService): void
    {
        $response = Gate::forUser($actor)->inspect('operate', $freshService);
        if ($response->denied()) {
            throw new AuthorizationException($response->message() ?: 'Akses tidak diizinkan.');
        }
    }

    private function lockedWorkActivityCount(int $serviceId): int
    {
        return (int) DB::table('service_activities')
            ->where('service_id', $serviceId)
            ->where('activity_type', ActivityType::WORK_PROGRESS->value)
            ->lockForUpdate()
            ->count();
    }

    private function lockedFinancialSummary(Service $freshService): FinancialSummary
    {
        $itemRow = DB::table('service_items')
            ->selectRaw('COUNT(*) AS approved_count, COALESCE(SUM(subtotal), 0) AS approved_cost')
            ->where('service_id', $freshService->id)
            ->where('item_type', ItemType::SERVICE->value)
            ->where('approval_status', ApprovalStatus::APPROVED->value)
            ->lockForUpdate()
            ->first();

        $paymentRow = DB::table('payments')
            ->selectRaw("COALESCE(SUM(CASE WHEN payment_type = 'REFUND' THEN -amount ELSE amount END), 0) AS paid_amount")
            ->where('service_id', $freshService->id)
            ->lockForUpdate()
            ->first();

        return FinancialSummary::calculate(
            estimatedCost: (int) ($freshService->estimated_cost ?? 0),
            serviceType: $freshService->service_type,
            approvedServiceCount: (int) ($itemRow->approved_count ?? 0),
            approvedServiceCost: (int) ($itemRow->approved_cost ?? 0),
            paid: (int) ($paymentRow->paid_amount ?? 0),
        );
    }

    /**
     * @param  array<int, UploadedFile>  $photos
     * @return array<int, array{stored_name: string, original_name: string, mime_type: string, size_bytes: int, public_token: string}>
     */
    private function storePickupPhotos(array $photos): array
    {
        $files = array_values($photos);

        if (count($files) < 1) {
            throw ValidationException::withMessages([
                'photos' => ActivityService::ERROR_MIN_PHOTO,
            ])->errorBag('pickup');
        }

        if (count($files) > PhotoStorage::MAX_FILES) {
            throw ValidationException::withMessages([
                'photos' => ActivityService::ERROR_MAX_PHOTO,
            ])->errorBag('pickup');
        }

        try {
            return $this->photoStorage->storeMany($files);
        } catch (ValidationException $exception) {
            throw ValidationException::withMessages($exception->errors())->errorBag('pickup');
        }
    }

    private function parseTargetStatus(mixed $raw): ServiceStatus
    {
        $resolved = $raw instanceof ServiceStatus
            ? $raw
            : (is_scalar($raw) ? ServiceStatus::tryFrom(trim((string) $raw)) : null);

        if ($resolved === null) {
            throw ValidationException::withMessages([
                'status' => 'Status tujuan tidak valid.',
            ])->errorBag('status');
        }

        return $resolved;
    }

    private function parseInteger(mixed $value): ?int
    {
        if (is_bool($value) || $value === null) {
            return null;
        }

        if (is_int($value)) {
            return $value;
        }

        if (is_string($value)) {
            $trimmed = trim($value);
            if (preg_match('/^-?\d+$/', $trimmed) === 1) {
                return (int) $trimmed;
            }
        }

        return null;
    }

    private function normalizeOptional(mixed $value): ?string
    {
        if (! is_scalar($value)) {
            return null;
        }

        $trimmed = trim((string) $value);

        return $trimmed !== '' ? $trimmed : null;
    }
}
