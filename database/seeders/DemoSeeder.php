<?php

namespace Database\Seeders;

use App\Enums\AdminServiceRating;
use App\Enums\ApprovalSource;
use App\Enums\ApprovalStatus;
use App\Enums\ItemType;
use App\Enums\PaymentMethod;
use App\Enums\PaymentType;
use App\Enums\ReviewResolution;
use App\Enums\Role;
use App\Enums\ServiceStatus;
use App\Models\Customer;
use App\Models\Diagnosis;
use App\Models\Service;
use App\Models\ServiceCounter;
use App\Models\ServiceItem;
use App\Models\User;
use App\Services\ActivityService;
use App\Services\ApprovalService;
use App\Services\DiagnosisService;
use App\Services\EstimateService;
use App\Services\PaymentService;
use App\Services\ProgressService;
use App\Services\ReviewService;
use App\Services\ServiceIntakeService;
use App\Services\TicketAssignmentService;
use Carbon\Carbon;
use Illuminate\Database\Seeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use RuntimeException;

class DemoSeeder extends Seeder
{
    public const string DEMO_PHONE_PREFIX = '62811000';

    private ServiceIntakeService $intakeService;

    private TicketAssignmentService $assignmentService;

    private DiagnosisService $diagnosisService;

    private EstimateService $estimateService;

    private ApprovalService $approvalService;

    private PaymentService $paymentService;

    private ActivityService $activityService;

    private ProgressService $progressService;

    private ReviewService $reviewService;

    private Carbon $baseNow;

    private Carbon $cursor;

    /** @var array<string, User> */
    private array $users = [];

    public function run(): void
    {
        $allowInProduction = filter_var(env('SEED_DEMO', false), FILTER_VALIDATE_BOOLEAN);

        if (app()->environment('production') && ! $allowInProduction) {
            throw new RuntimeException('DemoSeeder menolak berjalan di production tanpa SEED_DEMO=true.');
        }

        if ($this->hasDemoData()) {
            $this->command?->info('Data demo sudah ada.');

            return;
        }

        $this->intakeService = app(ServiceIntakeService::class);
        $this->assignmentService = app(TicketAssignmentService::class);
        $this->diagnosisService = app(DiagnosisService::class);
        $this->estimateService = app(EstimateService::class);
        $this->approvalService = app(ApprovalService::class);
        $this->paymentService = app(PaymentService::class);
        $this->activityService = app(ActivityService::class);
        $this->progressService = app(ProgressService::class);
        $this->reviewService = app(ReviewService::class);

        $this->users = $this->resolveUsers();

        $previousTestNow = Carbon::hasTestNow() ? Carbon::getTestNow() : null;
        $this->baseNow = Carbon::now();

        try {
            $scenarios = $this->scenarios();

            foreach ($scenarios as $scenario) {
                $this->runScenario($scenario);
            }
        } finally {
            Carbon::setTestNow($previousTestNow);
        }

        $this->command?->info('Data demo berhasil dibuat (30 tiket servis palsu).');
    }

    private function hasDemoData(): bool
    {
        return Customer::query()
            ->where('normalized_phone', 'like', self::DEMO_PHONE_PREFIX.'%')
            ->exists();
    }

    /**
     * Pastikan 5 akun seed tersedia tanpa menimpa akun yang sudah ada.
     *
     * @return array<string, User>
     */
    private function resolveUsers(): array
    {
        $defaults = [
            'kepala' => ['name' => 'Budi Santoso', 'role' => Role::KEPALA_TOKO],
            'admin1' => ['name' => 'Siti Rahmawati', 'role' => Role::ADMIN_SERVICE],
            'admin2' => ['name' => 'Rina Kusuma', 'role' => Role::ADMIN_SERVICE],
            'teknisi1' => ['name' => 'Andi Wijaya', 'role' => Role::TEKNISI],
            'teknisi2' => ['name' => 'Dedi Pratama', 'role' => Role::TEKNISI],
        ];

        $resolved = [];
        $passwordHash = null;

        foreach ($defaults as $username => $info) {
            $user = User::query()->where('username', $username)->first();

            if ($user === null) {
                $passwordHash ??= Hash::make('password');
                $user = User::query()->create([
                    'name' => $info['name'],
                    'username' => $username,
                    'email' => null,
                    'password' => $passwordHash,
                    'role' => $info['role'],
                    'is_active' => true,
                ]);
            }

            $resolved[$username] = $user;
        }

        return $resolved;
    }

    /**
     * Jalankan satu skenario tiket lengkap melewati service domain dengan waktu bergeser.
     *
     * @param  array<string, mixed>  $spec
     */
    private function runScenario(array $spec): void
    {
        $owner = $this->users[$spec['owner']];
        $technician = isset($spec['technician']) && $spec['technician'] !== null
            ? $this->users[$spec['technician']]
            : null;
        $initialTechnician = array_key_exists('initial_technician', $spec)
            ? ($spec['initial_technician'] !== null ? $this->users[$spec['initial_technician']] : null)
            : $technician;

        $this->setClock($this->resolveStartTimestamp($spec['period'], (int) $spec['slot'], (int) $spec['slots']));

        $estimatedCompletion = isset($spec['est_days'])
            ? $this->cursor->copy()->addDays((int) $spec['est_days'])->toDateString()
            : null;

        $intakeData = [
            'customer' => $spec['customer'],
            'device' => $spec['device'],
            'service' => [
                'service_type' => $spec['service_type'],
                'technician_id' => $spec['service_type'] === Service::TYPE_WARRANTY_CLAIM
                    ? null
                    : $initialTechnician?->id,
                'complaint' => $spec['complaint'],
                'condition_received' => $spec['condition_received'] ?? ServiceIntakeService::DEFAULT_CONDITION_RECEIVED,
                'accessories' => $spec['accessories'] ?? '',
                'estimated_completion' => $estimatedCompletion ?? '',
                'dp_amount' => (int) ($spec['dp_amount'] ?? 0),
                'dp_method' => $spec['dp_method'] ?? null,
            ],
        ];

        $expectedCode = $this->previewNextServiceCode();
        $service = $this->withDemoPhoto(
            label: 'KONDISI AWAL',
            ticketCode: $expectedCode,
            palette: 'intake',
            filename: 'intake-'.strtolower($expectedCode).'.png',
            callback: fn (UploadedFile $photo): Service => $this->intakeService->create($owner, $intakeData, [$photo]),
        );

        // Pengalihan teknisi bila dikonfigurasi (menguji TicketAssignmentService)
        if (isset($spec['transfer_technician'])) {
            $this->advanceClock(hours: 2, minutes: 15);
            $targetTech = $this->users[$spec['transfer_technician']['to']];
            $service = $this->assignmentService->assign($service, $owner, [
                'transfer_type' => TicketAssignmentService::TRANSFER_TECHNICIAN,
                'technician_id' => $targetTech->id,
                'reason' => $spec['transfer_technician']['reason'],
            ]);
            $technician = $targetTech;
        }

        // Claim garansi langsung dari intake + aktivitas claim
        if ($spec['service_type'] === Service::TYPE_WARRANTY_CLAIM) {
            if (isset($spec['claim_activity'])) {
                $this->advanceClock(hours: 4, minutes: 20);
                $this->withDemoPhoto(
                    label: 'CLAIM GARANSI',
                    ticketCode: $service->service_code,
                    palette: 'progress',
                    filename: 'claim-'.strtolower($service->service_code).'.png',
                    callback: fn (UploadedFile $photo) => $this->activityService->add(
                        $service,
                        $owner,
                        $spec['claim_activity'],
                        [$photo],
                    ),
                );
            }

            return;
        }

        // Mulai pemeriksaan (MASUK -> DICEK)
        if ($spec['start_check'] ?? false) {
            $this->advanceClock(hours: 2, minutes: 30);
            $service = $this->diagnosisService->startCheck($service, $technician);
        }

        // Alihkan ke Claim Garansi setelah pemeriksaan
        if (isset($spec['transfer_warranty'])) {
            $this->advanceClock(hours: 2, minutes: 10);
            $service = $this->assignmentService->assign($service, $owner, [
                'transfer_type' => TicketAssignmentService::TRANSFER_WARRANTY_CLAIM,
                'reason' => $spec['transfer_warranty'],
            ]);

            if (isset($spec['claim_activity'])) {
                $this->advanceClock(hours: 3, minutes: 30);
                $this->withDemoPhoto(
                    label: 'CLAIM GARANSI',
                    ticketCode: $service->service_code,
                    palette: 'progress',
                    filename: 'claim-'.strtolower($service->service_code).'.png',
                    callback: fn (UploadedFile $photo) => $this->activityService->add(
                        $service,
                        $owner,
                        $spec['claim_activity'],
                        [$photo],
                    ),
                );
            }

            return;
        }

        // Pembatalan manual pada tahap awal (mis. dari DICEK)
        if (isset($spec['cancel_early'])) {
            $this->advanceClock(hours: 3, minutes: 10);
            $service = $this->progressService->updateStatus($service, $owner, [
                'status' => ServiceStatus::DIBATALKAN->value,
                'note' => $spec['cancel_early'],
            ]);

            $this->applyPayments($service, $owner, $spec['payments'] ?? []);

            return;
        }

        // Diagnosis (DRAFT -> opsional SUBMITTED)
        /** @var Diagnosis|null $diagnosis */
        $diagnosis = null;
        if (isset($spec['diagnosis'])) {
            $this->advanceClock(hours: 3, minutes: 0);
            $diagnosis = $this->diagnosisService->create($service, $technician, $spec['diagnosis']);
            $service = $service->refresh();

            if ($spec['submit_diagnosis'] ?? false) {
                $this->advanceClock(hours: 1, minutes: 20);
                $diagnosis = $this->diagnosisService->submit($diagnosis, $technician);
                $service = $service->refresh();
            }
        }

        // Tambah item komponen (tanpa harga) & biaya jasa
        /** @var list<ServiceItem> $feeItems */
        $feeItems = [];
        if (isset($spec['components']) && $diagnosis !== null) {
            $this->advanceClock(hours: 1, minutes: 15);
            foreach ($spec['components'] as $component) {
                $this->estimateService->addItem($service, $owner, [
                    'item_type' => ItemType::COMPONENT->value,
                    'diagnosis_id' => $diagnosis->id,
                    'item_name' => $component['item_name'],
                    'qty' => $component['qty'] ?? 1,
                    'description' => $component['description'] ?? null,
                ]);
            }
        }

        if (isset($spec['fees'])) {
            $this->advanceClock(hours: 0, minutes: 30);
            foreach ($spec['fees'] as $fee) {
                $feeItems[] = $this->estimateService->addItem($service, $owner, [
                    'item_type' => ItemType::SERVICE->value,
                    'diagnosis_id' => $diagnosis?->id,
                    'item_name' => $fee['item_name'],
                    'qty' => $fee['qty'] ?? 1,
                    'unit_price' => $fee['unit_price'],
                    'description' => $fee['description'] ?? null,
                ]);
            }
        }

        // Siapkan Approval (diagnosis SUBMITTED -> REVIEWED, tiket -> MENUNGGU_PERSETUJUAN)
        if (($spec['prepare_approval'] ?? false) && $diagnosis !== null) {
            $this->advanceClock(hours: 0, minutes: 45);
            $this->estimateService->prepare($diagnosis, $owner);
            $service = $service->refresh();
        }

        // Siklus revisi approval: APP-1 REVISION_REQUESTED -> revisi biaya jasa -> kembali MENUNGGU_PERSETUJUAN
        if (isset($spec['revision']) && isset($feeItems[0])) {
            $this->advanceClock(hours: 2, minutes: 30);
            $this->approvalService->recordWithSource(
                service: $service,
                actor: $owner,
                data: [
                    'status' => ApprovalStatus::REVISION_REQUESTED->value,
                    'note' => $spec['revision']['request_note'],
                ],
                source: ApprovalSource::ADMIN,
            );
            $service = $service->refresh();

            $this->advanceClock(hours: 1, minutes: 45);
            $revisedFee = $spec['revision']['revised_fee'];
            $this->estimateService->updateServiceFee($feeItems[0]->refresh(), $owner, [
                'item_name' => $revisedFee['item_name'],
                'qty' => $revisedFee['qty'] ?? 1,
                'unit_price' => $revisedFee['unit_price'],
                'description' => $revisedFee['description'] ?? null,
            ]);
            $service = $service->refresh();
        }

        // Keputusan Approval (ADMIN atau CUSTOMER_TRACKING)
        if (isset($spec['approval'])) {
            $this->advanceClock(hours: 2, minutes: 10);
            $source = $spec['approval']['source'] === ApprovalSource::CUSTOMER_TRACKING->value
                ? ApprovalSource::CUSTOMER_TRACKING
                : ApprovalSource::ADMIN;
            $decision = ApprovalStatus::from($spec['approval']['status']);
            $historyNote = $source === ApprovalSource::CUSTOMER_TRACKING
                ? ($decision === ApprovalStatus::APPROVED
                    ? 'Pelanggan menyetujui pengajuan melalui tracking.'
                    : 'Pelanggan menolak pengajuan melalui tracking.')
                : null;

            $this->approvalService->recordWithSource(
                service: $service,
                actor: $owner,
                data: [
                    'status' => $decision->value,
                    'note' => $spec['approval']['note'],
                ],
                source: $source,
                historyNote: $historyNote,
            );
            $service = $service->refresh();
        }

        // Pembatalan setelah approval/estimasi bila dikonfigurasi
        if (isset($spec['cancel_after_estimate'])) {
            $this->advanceClock(hours: 3, minutes: 0);
            $service = $this->progressService->updateStatus($service, $owner, [
                'status' => ServiceStatus::DIBATALKAN->value,
                'note' => $spec['cancel_after_estimate'],
            ]);
            $this->applyPayments($service, $owner, $spec['payments'] ?? []);

            return;
        }

        // Pembayaran awal/sebagian/refund setelah penolakan
        if ($service->status === ServiceStatus::DITOLAK_PELANGGAN) {
            $this->applyPayments($service, $owner, $spec['payments'] ?? []);

            return;
        }

        // Aktivitas pengerjaan & status Menunggu Komponen / kembali Proses
        if (isset($spec['activities_before_wait'])) {
            foreach ($spec['activities_before_wait'] as $index => $activity) {
                $this->advanceClock(hours: 3, minutes: 20);
                $this->withDemoPhoto(
                    label: 'PROGRES KERJA',
                    ticketCode: $service->service_code,
                    palette: 'progress',
                    filename: 'progres-'.strtolower($service->service_code).'-'.($index + 1).'.png',
                    callback: fn (UploadedFile $photo) => $this->activityService->add(
                        $service,
                        $technician,
                        $activity,
                        [$photo],
                    ),
                );
            }
        }

        if (isset($spec['wait_component'])) {
            $this->advanceClock(hours: 2, minutes: 15);
            $service = $this->progressService->updateStatus($service, $technician, [
                'status' => ServiceStatus::MENUNGGU_SPAREPART->value,
                'note' => $spec['wait_component']['note'],
                'duration_amount' => $spec['wait_component']['duration_amount'],
                'duration_unit' => $spec['wait_component']['duration_unit'],
            ]);

            if ($spec['resume_from_wait'] ?? false) {
                $this->advanceClock(hours: 18, minutes: 30);
                $service = $this->progressService->updateStatus($service, $technician, [
                    'status' => ServiceStatus::PROSES->value,
                    'note' => 'Komponen tiba, pengerjaan dilanjutkan.',
                ]);
            }
        }

        if (isset($spec['activities'])) {
            foreach ($spec['activities'] as $index => $activity) {
                $this->advanceClock(hours: 3, minutes: 45);
                $this->withDemoPhoto(
                    label: 'PROGRES KERJA',
                    ticketCode: $service->service_code,
                    palette: 'progress',
                    filename: 'kerja-'.strtolower($service->service_code).'-'.($index + 1).'.png',
                    callback: fn (UploadedFile $photo) => $this->activityService->add(
                        $service,
                        $technician,
                        $activity,
                        [$photo],
                    ),
                );
            }
        }

        // Teknisi menandai SELESAI
        if ($spec['mark_done'] ?? false) {
            $this->advanceClock(hours: 2, minutes: 10);
            $service = $this->progressService->updateStatus($service, $technician, [
                'status' => ServiceStatus::SELESAI->value,
                'note' => $spec['done_note'] ?? 'Pengerjaan dan pengujian fungsi selesai.',
            ]);
        }

        // Pembayaran sebelum siap diambil / serah terima
        $this->applyPayments($service, $owner, $spec['payments'] ?? []);

        // Admin menandai SIAP DIAMBIL (SELESAI -> MENUNGGU_DIAMBIL)
        if ($spec['ready_for_pickup'] ?? false) {
            $this->advanceClock(hours: 2, minutes: 0);
            $service = $this->progressService->markReadyForPickup($service, $owner);
        }

        // Pembayaran pelunasan saat MENUNGGU_DIAMBIL
        $this->applyPayments($service, $owner, $spec['payments_at_pickup'] ?? []);

        // Serah terima perangkat (MENUNGGU_DIAMBIL -> DIAMBIL) + foto bukti serah terima
        if ($spec['pickup'] ?? false) {
            $this->advanceClock(hours: 3, minutes: 15);
            $pickupNote = is_string($spec['pickup']) ? $spec['pickup'] : 'Perangkat diserahkan dan dicek bersama pelanggan.';
            $service = $this->withDemoPhoto(
                label: 'SERAH TERIMA',
                ticketCode: $service->service_code,
                palette: 'handover',
                filename: 'pickup-'.strtolower($service->service_code).'.png',
                callback: fn (UploadedFile $photo): Service => $this->progressService->pickup(
                    $service,
                    $owner,
                    $pickupNote,
                    [$photo],
                ),
            );
        }

        // Ulasan pelanggan (hanya untuk sebagian tiket DIAMBIL)
        if (isset($spec['review'])) {
            $this->advanceClock(hours: 4, minutes: 30);
            $this->reviewService->submit($service, $spec['review']);
        }
    }

    /**
     * @param  list<array{amount: int, payment_type: string, payment_method: string, note?: string}>  $payments
     */
    private function applyPayments(Service $service, User $actor, array $payments): void
    {
        foreach ($payments as $payment) {
            $this->advanceClock(hours: 1, minutes: 10);
            $this->paymentService->record($service, $actor, $payment);
        }
    }

    private function resolveStartTimestamp(string $period, int $slot, int $totalSlots): Carbon
    {
        if ($period === 'last_month') {
            $lastMonthStart = $this->baseNow->copy()->subMonthNoOverflow()->startOfMonth()->setTime(9, 0);
            $earliest = $this->baseNow->copy()->subDays(44)->setTime(9, 0);
            $windowStart = $lastMonthStart->greaterThan($earliest) ? $lastMonthStart : $earliest;
            $windowEnd = $this->baseNow->copy()->subMonthNoOverflow()->endOfMonth()->subDays(2)->setTime(16, 0);

            if ($windowEnd->lessThanOrEqualTo($windowStart)) {
                $windowEnd = $windowStart->copy()->addDays(2);
            }

            $spanMinutes = max(60, (int) $windowStart->diffInMinutes($windowEnd));
            $offsetMinutes = (int) round(($spanMinutes * $slot) / max(1, $totalSlots));

            return $windowStart->copy()->addMinutes($offsetMinutes);
        }

        $monthStart = $this->baseNow->copy()->startOfMonth()->setTime(8, 30);
        $latestStart = $this->baseNow->copy()->subHours(1);
        if ($latestStart->lessThanOrEqualTo($monthStart)) {
            $monthStart = $this->baseNow->copy()->startOfMonth();
            $latestStart = $this->baseNow->copy()->subMinutes(5);
            if ($latestStart->lessThan($monthStart)) {
                $latestStart = $monthStart->copy();
            }
        }

        $spanMinutes = max(30, (int) $monthStart->diffInMinutes($latestStart));
        $offsetMinutes = (int) round(($spanMinutes * $slot) / max(1, $totalSlots));

        return $monthStart->copy()->addMinutes($offsetMinutes);
    }

    private function setClock(Carbon $time): void
    {
        $clamped = $time->greaterThan($this->baseNow)
            ? $this->baseNow->copy()->subMinutes(5)
            : $time->copy();

        $this->cursor = $clamped;
        Carbon::setTestNow($this->cursor);
    }

    private function advanceClock(int $hours, int $minutes = 0): void
    {
        $candidate = $this->cursor->copy()->addHours($hours)->addMinutes($minutes);

        if ($candidate->greaterThan($this->baseNow)) {
            $remaining = max(1, (int) $this->cursor->diffInSeconds($this->baseNow));
            $step = max(5, min(60, intdiv($remaining, 4)));
            $candidate = $this->cursor->copy()->addSeconds($step);

            if ($candidate->greaterThan($this->baseNow)) {
                $candidate = $this->baseNow->copy();
            }
        }

        $this->cursor = $candidate;
        Carbon::setTestNow($this->cursor);
    }

    private function previewNextServiceCode(): string
    {
        $year = (int) $this->cursor->year;
        $last = (int) (ServiceCounter::query()->where('year', $year)->value('last_number') ?? 0);

        return sprintf('SRV-%d-%04d', $year, $last + 1);
    }

    /**
     * Buat PNG demo sederhana memakai GD, bungkus sebagai UploadedFile, lalu bersihkan file sementara.
     *
     * @template TReturn
     *
     * @param  callable(UploadedFile): TReturn  $callback
     * @return TReturn
     */
    private function withDemoPhoto(
        string $label,
        string $ticketCode,
        string $palette,
        string $filename,
        callable $callback,
    ): mixed {
        $tmpPath = $this->generateDemoPng($label, $ticketCode, $palette);

        try {
            $uploaded = new UploadedFile(
                path: $tmpPath,
                originalName: $filename,
                mimeType: 'image/png',
                error: UPLOAD_ERR_OK,
                test: true,
            );

            return $callback($uploaded);
        } finally {
            if (is_file($tmpPath)) {
                @unlink($tmpPath);
            }
        }
    }

    private function generateDemoPng(string $label, string $ticketCode, string $palette): string
    {
        if (! extension_loaded('gd')) {
            throw new RuntimeException('Ekstensi PHP GD wajib aktif untuk membuat foto demo.');
        }

        $width = 480;
        $height = 320;
        $image = imagecreatetruecolor($width, $height);
        if ($image === false) {
            throw new RuntimeException('Gagal menginisialisasi kanvas GD untuk foto demo.');
        }

        [$bgR, $bgG, $bgB, $accentR, $accentG, $accentB] = match ($palette) {
            'progress' => [34, 62, 84, 59, 130, 178],
            'handover' => [34, 92, 68, 52, 152, 108],
            default => [186, 62, 44, 229, 83, 61],
        };

        $bgColor = imagecolorallocate($image, $bgR, $bgG, $bgB);
        $accentColor = imagecolorallocate($image, $accentR, $accentG, $accentB);
        $white = imagecolorallocate($image, 255, 255, 255);
        $muted = imagecolorallocate($image, 245, 236, 232);

        imagefilledrectangle($image, 0, 0, $width - 1, $height - 1, $bgColor);
        imagefilledrectangle($image, 20, 20, $width - 21, 78, $accentColor);
        imagerectangle($image, 12, 12, $width - 13, $height - 13, $white);

        imagestring($image, 5, 36, 40, 'FOTO DEMO', $white);
        imagestring($image, 4, 36, 118, $ticketCode, $white);
        imagestring($image, 3, 36, 156, $label, $muted);
        imagestring($image, 2, 36, 268, 'E-Service TPWF - Data Simulasi', $muted);

        $tmpBase = tempnam(sys_get_temp_dir(), 'eservis-demo-');
        if ($tmpBase === false) {
            imagedestroy($image);
            throw new RuntimeException('Gagal membuat file sementara untuk foto demo.');
        }

        $tmpPath = $tmpBase.'.png';
        @unlink($tmpBase);

        $saved = imagepng($image, $tmpPath);
        imagedestroy($image);

        if (! $saved) {
            throw new RuntimeException('Gagal menyimpan gambar PNG demo.');
        }

        return $tmpPath;
    }

    /**
     * 30 skenario tiket realistis (8 bulan lalu + 22 bulan ini) mencakup semua 12 status,
     * variasi peran, komponen tanpa harga, biaya jasa, siklus revisi APP-1->APP-2,
     * approval tracking publik, DP/sebagian/lunas/refund, serah terima, dan ulasan 1-5 bintang.
     *
     * @return list<array<string, mixed>>
     */
    private function scenarios(): array
    {
        $customers = [
            1 => ['name' => 'Ahmad Fauzi', 'phone' => '08110000001', 'address' => 'Jl. Sudirman No. 12, Makassar'],
            2 => ['name' => 'Dewi Lestari', 'phone' => '08110000002', 'address' => 'Jl. Pettarani Blok B4, Makassar'],
            3 => ['name' => 'Rizky Pratama', 'phone' => '08110000003', 'address' => 'Jl. Perintis Kemerdekaan KM 9, Makassar'],
            4 => ['name' => 'Nurul Hidayah', 'phone' => '08110000004', 'address' => 'Jl. Hertasning Raya No. 27, Makassar'],
            5 => ['name' => 'Hendro Gunawan', 'phone' => '08110000005', 'address' => 'Jl. Pengayoman No. 8, Makassar'],
            6 => ['name' => 'Putri Wulandari', 'phone' => '08110000006', 'address' => 'Jl. Veteran Selatan No. 45, Makassar'],
            7 => ['name' => 'Fajar Nugroho', 'phone' => '08110000007', 'address' => 'Jl. Ratulangi No. 19, Makassar'],
            8 => ['name' => 'Siti Aminah', 'phone' => '08110000008', 'address' => 'Jl. Alauddin No. 63, Makassar'],
            9 => ['name' => 'Bagus Setiawan', 'phone' => '08110000009', 'address' => 'Jl. Urip Sumoharjo No. 14, Makassar'],
            10 => ['name' => 'Maya Sari', 'phone' => '08110000010', 'address' => 'Jl. Boulevard Panakkukang No. 5, Makassar'],
            11 => ['name' => 'Arif Rahman', 'phone' => '08110000011', 'address' => 'Jl. Antang Raya No. 31, Makassar'],
            12 => ['name' => 'Citra Kirana', 'phone' => '08110000012', 'address' => 'Jl. Tamalanrea Indah No. 22, Makassar'],
            13 => ['name' => 'Yusuf Maulana', 'phone' => '08110000013', 'address' => 'Jl. Toddopuli Raya Timur No. 11, Makassar'],
            14 => ['name' => 'Intan Permata', 'phone' => '08110000014', 'address' => 'Jl. Cendrawasih No. 39, Makassar'],
            15 => ['name' => 'Rudi Hartono', 'phone' => '08110000015', 'address' => 'Jl. Gunung Latimojong No. 7, Makassar'],
            16 => ['name' => 'Laila Maghfirah', 'phone' => '08110000016', 'address' => 'Jl. Sunu Kompleks Unhas Blok C, Makassar'],
            17 => ['name' => 'Dimas Saputra', 'phone' => '08110000017', 'address' => 'Jl. Abdullah Daeng Sirua No. 50, Makassar'],
            18 => ['name' => 'Nadia Kusuma', 'phone' => '08110000018', 'address' => 'Jl. Bontolempangan No. 16, Makassar'],
            19 => ['name' => 'Taufik Ismail', 'phone' => '08110000019', 'address' => 'Jl. Somba Opu No. 28, Makassar'],
            20 => ['name' => 'Rani Anggraini', 'phone' => '08110000020', 'address' => 'Jl. Landak Baru No. 41, Makassar'],
            21 => ['name' => 'Ilham Akbar', 'phone' => '08110000021', 'address' => 'Jl. Metro Tanjung Bunga No. 9, Makassar'],
            22 => ['name' => 'Kartika Dewi', 'phone' => '08110000022', 'address' => 'Jl. Kumala No. 72, Makassar'],
            23 => ['name' => 'Eko Wahyudi', 'phone' => '08110000023', 'address' => 'Jl. Tinumbu No. 18, Makassar'],
            24 => ['name' => 'Farah Diba', 'phone' => '08110000024', 'address' => 'Jl. Racing Centre No. 25, Makassar'],
        ];

        return [
            // === BULAN LALU (8 tiket: 5 DIAMBIL, 1 DITOLAK_PELANGGAN, 1 DIBATALKAN, 1 CLAIM_GARANSI) ===
            [
                'period' => 'last_month', 'slot' => 0, 'slots' => 8,
                'owner' => 'admin1', 'technician' => 'teknisi1',
                'customer' => $customers[1],
                'device' => ['device_type' => 'Laptop', 'brand' => 'Asus', 'model' => 'VivoBook 14 A416', 'serial_number' => 'SN-ASUS-41601'],
                'service_type' => 'Perbaikan',
                'complaint' => 'Laptop sangat lambat saat booting dan sering hang ketika membuka browser.',
                'accessories' => 'Charger original, tas laptop',
                'est_days' => 3,
                'dp_amount' => 100000, 'dp_method' => PaymentMethod::CASH->value,
                'start_check' => true,
                'diagnosis' => [
                    'diagnosis' => 'Harddisk bawaan mengalami bad sector sehingga baca tulis sangat lambat.',
                    'damage_found' => 'HDD 1TB kesehatan 32% (bad sector).',
                    'recommended_action' => 'Migrasi sistem ke SSD NVMe 512GB dan instal ulang Windows.',
                    'technician_note' => 'Data dokumen pelanggan aman untuk dicadangkan.',
                ],
                'submit_diagnosis' => true,
                'components' => [
                    ['item_name' => 'SSD NVMe M.2 512 GB', 'qty' => 1, 'description' => 'Pengganti penyimpanan utama'],
                ],
                'fees' => [
                    ['item_name' => 'Jasa Pemasangan SSD & Instal Ulang OS', 'qty' => 1, 'unit_price' => 250000, 'description' => 'Termasuk backup data dan driver'],
                    ['item_name' => 'Pembersihan Kipas & Ganti Thermal Paste', 'qty' => 1, 'unit_price' => 100000, 'description' => 'Maintenance pendingin'],
                ],
                'prepare_approval' => true,
                'approval' => ['source' => ApprovalSource::ADMIN->value, 'status' => ApprovalStatus::APPROVED->value, 'note' => 'Pelanggan setuju via telepon.'],
                'activities' => [
                    ['note' => 'Memasang SSD NVMe 512GB, mencadangkan data, dan instal ulang Windows.', 'duration_amount' => 2, 'duration_unit' => 'HOUR'],
                    ['note' => 'Pembersihan kipas, penggantian thermal paste, dan uji kestabilan suhu.', 'duration_amount' => 45, 'duration_unit' => 'MINUTE'],
                ],
                'mark_done' => true,
                'ready_for_pickup' => true,
                'payments_at_pickup' => [
                    ['amount' => 250000, 'payment_type' => PaymentType::FINAL_PAYMENT->value, 'payment_method' => PaymentMethod::TRANSFER->value, 'note' => 'Pelunasan saat pengambilan perangkat.'],
                ],
                'pickup' => 'Perangkat diuji menyala normal di depan pelanggan.',
                'review' => ['rating' => 5, 'resolution' => ReviewResolution::RESOLVED->value, 'admin_service' => AdminServiceRating::GOOD->value, 'comment' => 'Laptop jadi jauh lebih cepat, pelayanan ramah dan transparan.'],
            ],
            [
                'period' => 'last_month', 'slot' => 1, 'slots' => 8,
                'owner' => 'admin2', 'technician' => 'teknisi2',
                'customer' => $customers[2],
                'device' => ['device_type' => 'Laptop', 'brand' => 'Lenovo', 'model' => 'ThinkPad T480', 'serial_number' => 'SN-LNV-48002'],
                'service_type' => 'Perbaikan',
                'complaint' => 'Laptop mati total setelah terkena lonjakan listrik saat diisi daya.',
                'accessories' => 'Charger USB-C',
                'est_days' => 5,
                'start_check' => true,
                'diagnosis' => [
                    'diagnosis' => 'IC charging pada jalur daya 19V mengalami korsleting.',
                    'damage_found' => 'Mosfet input dan IC charger short.',
                    'recommended_action' => 'Perbaikan jalur daya motherboard dan penggantian IC charger.',
                ],
                'submit_diagnosis' => true,
                'components' => [
                    ['item_name' => 'IC Charger BQ24780S', 'qty' => 1, 'description' => 'Komponen jalur daya motherboard'],
                ],
                'fees' => [
                    ['item_name' => 'Jasa Perbaikan Motherboard Jalur Daya', 'qty' => 1, 'unit_price' => 450000, 'description' => 'Pengukuran, penggantian IC, dan burn-in test'],
                ],
                'prepare_approval' => true,
                'approval' => ['source' => ApprovalSource::CUSTOMER_TRACKING->value, 'status' => ApprovalStatus::APPROVED->value, 'note' => 'Disetujui pelanggan lewat halaman tracking.'],
                'activities' => [
                    ['note' => 'Mengganti IC charger dan mosfet input, tegangan 19V kembali normal.', 'duration_amount' => 3, 'duration_unit' => 'HOUR'],
                ],
                'mark_done' => true,
                'payments' => [
                    ['amount' => 200000, 'payment_type' => PaymentType::PAYMENT->value, 'payment_method' => PaymentMethod::QRIS->value, 'note' => 'Pembayaran sebagian via QRIS.'],
                ],
                'ready_for_pickup' => true,
                'payments_at_pickup' => [
                    ['amount' => 250000, 'payment_type' => PaymentType::FINAL_PAYMENT->value, 'payment_method' => PaymentMethod::QRIS->value, 'note' => 'Pelunasan saat serah terima.'],
                ],
                'pickup' => 'Pengisian daya baterai berfungsi normal, perangkat diterima pelanggan.',
                'review' => ['rating' => 4, 'resolution' => ReviewResolution::RESOLVED->value, 'admin_service' => AdminServiceRating::GOOD->value, 'comment' => 'Berfungsi kembali dengan baik, update status di tracking sangat membantu.'],
            ],
            [
                'period' => 'last_month', 'slot' => 2, 'slots' => 8,
                'owner' => 'admin1', 'technician' => 'teknisi2',
                'customer' => $customers[3],
                'device' => ['device_type' => 'Laptop', 'brand' => 'HP', 'model' => 'Pavilion 15-eg', 'serial_number' => 'SN-HP-15003'],
                'service_type' => 'Perbaikan',
                'complaint' => 'Beberapa tombol keyboard tidak merespons dan touchpad kadang loncat.',
                'accessories' => 'Unit saja',
                'est_days' => 4,
                'dp_amount' => 100000, 'dp_method' => PaymentMethod::CASH->value,
                'start_check' => true,
                'diagnosis' => [
                    'diagnosis' => 'Fleksibel keyboard korosi dan touchpad perlu kalibrasi ulang.',
                    'damage_found' => 'Jalur matriks tombol E, R, T putus.',
                    'recommended_action' => 'Penggantian unit keyboard dan pembersihan soket touchpad.',
                ],
                'submit_diagnosis' => true,
                'components' => [
                    ['item_name' => 'Keyboard HP Pavilion 15 Backlit', 'qty' => 1, 'description' => 'Unit keyboard pengganti'],
                ],
                'fees' => [
                    ['item_name' => 'Jasa Bongkar & Penggantian Keyboard Tanam', 'qty' => 1, 'unit_price' => 325000, 'description' => 'Termasuk pembersihan soket touchpad'],
                ],
                'prepare_approval' => true,
                'revision' => [
                    'request_note' => 'Pelanggan menanyakan penyesuaian jasa penggantian keyboard.',
                    'revised_fee' => [
                        'item_name' => 'Jasa Penggantian Keyboard Tanam (Paket Hemat)',
                        'qty' => 1,
                        'unit_price' => 275000,
                        'description' => 'Penyesuaian biaya jasa sesuai kesepakatan',
                    ],
                ],
                'approval' => ['source' => ApprovalSource::ADMIN->value, 'status' => ApprovalStatus::APPROVED->value, 'note' => 'Pelanggan setuju setelah revisi biaya jasa.'],
                'activities' => [
                    ['note' => 'Mengganti keyboard tanam dan menguji seluruh tombol serta touchpad.', 'duration_amount' => 2, 'duration_unit' => 'HOUR'],
                ],
                'mark_done' => true,
                'payments' => [
                    ['amount' => 175000, 'payment_type' => PaymentType::PAYMENT->value, 'payment_method' => PaymentMethod::CASH->value, 'note' => 'Pembayaran tunai oleh keluarga pelanggan.'],
                    ['amount' => 50000, 'payment_type' => PaymentType::REFUND->value, 'payment_method' => PaymentMethod::CASH->value, 'note' => 'Koreksi kelebihan pembayaran tunai (alih ke QRIS).'],
                ],
                'ready_for_pickup' => true,
                'payments_at_pickup' => [
                    ['amount' => 50000, 'payment_type' => PaymentType::FINAL_PAYMENT->value, 'payment_method' => PaymentMethod::QRIS->value, 'note' => 'Pelunasan selisih koreksi via QRIS.'],
                ],
                'pickup' => 'Keyboard dan touchpad dites normal sebelum dibawa pulang.',
                'review' => ['rating' => 3, 'resolution' => ReviewResolution::PARTIAL->value, 'admin_service' => AdminServiceRating::FAIR->value, 'comment' => 'Keyboard normal, hanya sempat menunggu revisi estimasi agak lama.'],
            ],
            [
                'period' => 'last_month', 'slot' => 3, 'slots' => 8,
                'owner' => 'admin2', 'technician' => 'teknisi1',
                'customer' => $customers[4],
                'device' => ['device_type' => 'Printer', 'brand' => 'Epson', 'model' => 'L3210 EcoTank', 'serial_number' => 'SN-EPS-32104'],
                'service_type' => 'Maintenance',
                'complaint' => 'Hasil cetak bergaris putih dan warna kuning tidak keluar.',
                'accessories' => 'Kabel power, kabel USB',
                'est_days' => 2,
                'start_check' => true,
                'diagnosis' => [
                    'diagnosis' => 'Nozzle print head tersumbat tinta kering dan selang tinta kemasukan udara.',
                    'damage_found' => 'Nozzle kuning buntu 70%.',
                    'recommended_action' => 'Flushing print head dan purging selang tinta.',
                ],
                'submit_diagnosis' => true,
                'fees' => [
                    ['item_name' => 'Jasa Flushing Print Head & Kalibrasi Nozzle', 'qty' => 1, 'unit_price' => 200000, 'description' => 'Termasuk uji cetak warna'],
                ],
                'prepare_approval' => true,
                'approval' => ['source' => ApprovalSource::ADMIN->value, 'status' => ApprovalStatus::APPROVED->value, 'note' => 'Disetujui langsung di konter.'],
                'activities' => [
                    ['note' => 'Flushing print head dengan cairan pembersih dan head cleaning 3 siklus.', 'duration_amount' => 90, 'duration_unit' => 'MINUTE'],
                ],
                'mark_done' => true,
                'ready_for_pickup' => true,
                'payments_at_pickup' => [
                    ['amount' => 200000, 'payment_type' => PaymentType::FINAL_PAYMENT->value, 'payment_method' => PaymentMethod::CASH->value, 'note' => 'Lunas tunai.'],
                ],
                'pickup' => 'Hasil nozzle check penuh, diserahkan bersama kabel.',
                'review' => ['rating' => 2, 'resolution' => ReviewResolution::PARTIAL->value, 'admin_service' => AdminServiceRating::FAIR->value, 'comment' => 'Hasil cetak membaik namun tinta kuning masih sedikit pudar pada kertas foto.'],
            ],
            [
                'period' => 'last_month', 'slot' => 4, 'slots' => 8,
                'owner' => 'kepala', 'technician' => 'teknisi1',
                'customer' => $customers[5],
                'device' => ['device_type' => 'PC', 'brand' => 'Rakitan', 'model' => 'Core i5 Office Tower', 'serial_number' => 'SN-PC-05005'],
                'service_type' => 'Perbaikan',
                'complaint' => 'PC sering restart mendadak saat menjalankan aplikasi akuntansi.',
                'accessories' => 'Kabel power',
                'est_days' => 3,
                'start_check' => true,
                'diagnosis' => [
                    'diagnosis' => 'Tegangan 12V pada power supply turun di bawah batas normal saat beban kerja.',
                    'damage_found' => 'PSU 450W drop tegangan dan kapasitor menggelembung.',
                    'recommended_action' => 'Ganti PSU baru 500W 80+ dan rapikan manajemen kabel.',
                ],
                'submit_diagnosis' => true,
                'components' => [
                    ['item_name' => 'Power Supply 500W 80+ Bronze', 'qty' => 1, 'description' => 'Unit PSU pengganti'],
                ],
                'fees' => [
                    ['item_name' => 'Jasa Penggantian PSU & Uji Stabilitas Sistem', 'qty' => 1, 'unit_price' => 320000, 'description' => 'Termasuk pembersihan debu casing'],
                ],
                'prepare_approval' => true,
                'approval' => ['source' => ApprovalSource::ADMIN->value, 'status' => ApprovalStatus::APPROVED->value, 'note' => 'Disetujui Kepala Toko atas konfirmasi pelanggan.'],
                'activities' => [
                    ['note' => 'Memasang PSU baru, merapikan kabel, dan stress test 2 jam stabil.', 'duration_amount' => 2, 'duration_unit' => 'HOUR'],
                ],
                'mark_done' => true,
                'ready_for_pickup' => true,
                'payments_at_pickup' => [
                    ['amount' => 320000, 'payment_type' => PaymentType::FINAL_PAYMENT->value, 'payment_method' => PaymentMethod::TRANSFER->value, 'note' => 'Transfer rekening toko.'],
                ],
                'pickup' => 'PC diuji nyala stabil dan diserahkan ke kurir kantor pelanggan.',
                // Sengaja tanpa ulasan agar fitur kirim ulasan publik bisa diuji pada tiket DIAMBIL ini
            ],
            [
                'period' => 'last_month', 'slot' => 5, 'slots' => 8,
                'owner' => 'admin1', 'technician' => 'teknisi1',
                'customer' => $customers[6],
                'device' => ['device_type' => 'Laptop', 'brand' => 'Acer', 'model' => 'Nitro 5 AN515', 'serial_number' => 'SN-ACR-51506'],
                'service_type' => 'Perbaikan',
                'complaint' => 'Layar blank hitam saat menyala, gambar hanya muncul lewat HDMI eksternal.',
                'accessories' => 'Charger 180W',
                'est_days' => 5,
                'dp_amount' => 100000, 'dp_method' => PaymentMethod::CASH->value,
                'start_check' => true,
                'diagnosis' => [
                    'diagnosis' => 'Panel LCD pecah bagian dalam dan jalur backlight bermasalah.',
                    'damage_found' => 'Panel IPS 144Hz rusak permanen.',
                    'recommended_action' => 'Ganti panel layar 15.6 inci FHD 144Hz.',
                ],
                'submit_diagnosis' => true,
                'components' => [
                    ['item_name' => 'Panel LCD 15.6" FHD 144Hz 40-pin', 'qty' => 1, 'description' => 'Layar pengganti gaming'],
                ],
                'fees' => [
                    ['item_name' => 'Jasa Penggantian Panel LCD & Kalibrasi Engsel', 'qty' => 1, 'unit_price' => 650000, 'description' => 'Termasuk cek kabel eDP'],
                ],
                'prepare_approval' => true,
                'approval' => ['source' => ApprovalSource::CUSTOMER_TRACKING->value, 'status' => ApprovalStatus::REJECTED->value, 'note' => 'Biaya melebihi anggaran saat ini, unit diambil dulu.'],
                'payments' => [
                    ['amount' => 100000, 'payment_type' => PaymentType::REFUND->value, 'payment_method' => PaymentMethod::CASH->value, 'note' => 'Pengembalian penuh DP karena pelanggan menolak estimasi.'],
                ],
            ],
            [
                'period' => 'last_month', 'slot' => 6, 'slots' => 8,
                'owner' => 'admin1', 'technician' => 'teknisi2',
                'customer' => $customers[7],
                'device' => ['device_type' => 'Monitor', 'brand' => 'LG', 'model' => '24MK600M', 'serial_number' => 'SN-LG-24007'],
                'service_type' => 'Pemeriksaan',
                'complaint' => 'Muncul garis vertikal tipis di sisi kanan layar.',
                'accessories' => 'Adaptor monitor',
                'est_days' => 2,
                'dp_amount' => 50000, 'dp_method' => PaymentMethod::QRIS->value,
                'start_check' => true,
                'cancel_early' => 'Pelanggan membatalkan servis karena memilih membeli monitor baru.',
                'payments' => [
                    ['amount' => 50000, 'payment_type' => PaymentType::REFUND->value, 'payment_method' => PaymentMethod::TRANSFER->value, 'note' => 'Refund DP pembatalan servis.'],
                ],
            ],
            [
                'period' => 'last_month', 'slot' => 7, 'slots' => 8,
                'owner' => 'admin2', 'technician' => null,
                'customer' => $customers[8],
                'device' => ['device_type' => 'Laptop', 'brand' => 'Asus', 'model' => 'ZenBook 14 OLED', 'serial_number' => 'SN-ASUS-14008'],
                'service_type' => Service::TYPE_WARRANTY_CLAIM,
                'complaint' => 'Speaker kiri sember dalam masa garansi resmi tahun pertama.',
                'accessories' => 'Dus lengkap, kartu garansi, charger',
                'est_days' => 14,
                'claim_activity' => [
                    'note' => 'Unit dan kelengkapan dikirim ke Asus Service Center resmi Makassar.',
                    'duration_amount' => 1,
                    'duration_unit' => 'HOUR',
                ],
            ],

            // === BULAN INI (22 tiket mencakup semua 12 status) ===
            // 2 DIAMBIL bulan ini (ulasan 5★ & 1★)
            [
                'period' => 'this_month', 'slot' => 0, 'slots' => 22,
                'owner' => 'admin1', 'technician' => 'teknisi1',
                'customer' => $customers[9],
                'device' => ['device_type' => 'Laptop', 'brand' => 'Dell', 'model' => 'Inspiron 14 5420', 'serial_number' => 'SN-DLL-54209'],
                'service_type' => 'Perbaikan',
                'complaint' => 'Engsel kanan patah sehingga penutup layar sulit ditutup rapat.',
                'accessories' => 'Charger original',
                'est_days' => 4,
                'dp_amount' => 150000, 'dp_method' => PaymentMethod::TRANSFER->value,
                'start_check' => true,
                'diagnosis' => [
                    'diagnosis' => 'Dudukan baut engsel kanan pada casing bawah pecah dan layar sedikit terangkat.',
                    'damage_found' => 'Engsel kanan kaku dan dudukan mur lepas.',
                    'recommended_action' => 'Rekonstruksi dudukan engsel, pelumasan engsel, dan perapihan bezel.',
                ],
                'submit_diagnosis' => true,
                'components' => [
                    ['item_name' => 'Set Engsel Dell Inspiron 5420', 'qty' => 1, 'description' => 'Sepasang engsel kiri-kanan'],
                ],
                'fees' => [
                    ['item_name' => 'Jasa Perbaikan Dudukan Engsel & Kalibrasi Layar', 'qty' => 1, 'unit_price' => 500000, 'description' => 'Termasuk penguatan casing'],
                ],
                'prepare_approval' => true,
                'approval' => ['source' => ApprovalSource::ADMIN->value, 'status' => ApprovalStatus::APPROVED->value, 'note' => 'Pelanggan setuju dikerjakan.'],
                'activities' => [
                    ['note' => 'Rekonstruksi dudukan engsel dan pemasangan set engsel baru.', 'duration_amount' => 3, 'duration_unit' => 'HOUR'],
                ],
                'mark_done' => true,
                'payments' => [
                    ['amount' => 150000, 'payment_type' => PaymentType::PAYMENT->value, 'payment_method' => PaymentMethod::QRIS->value, 'note' => 'Cicilan kedua via QRIS.'],
                ],
                'ready_for_pickup' => true,
                'payments_at_pickup' => [
                    ['amount' => 200000, 'payment_type' => PaymentType::FINAL_PAYMENT->value, 'payment_method' => PaymentMethod::TRANSFER->value, 'note' => 'Pelunasan via transfer.'],
                ],
                'pickup' => 'Engsel kokoh dan mulus dibuka-tutup, pelanggan puas.',
                'review' => ['rating' => 5, 'resolution' => ReviewResolution::RESOLVED->value, 'admin_service' => AdminServiceRating::GOOD->value, 'comment' => 'Rapi seperti baru, pengerjaan tepat waktu!'],
            ],
            [
                'period' => 'this_month', 'slot' => 1, 'slots' => 22,
                'owner' => 'admin2', 'technician' => 'teknisi2',
                'customer' => $customers[10],
                'device' => ['device_type' => 'Monitor', 'brand' => 'Samsung', 'model' => 'Essential S3 24"', 'serial_number' => 'SN-SMS-24010'],
                'service_type' => 'Perbaikan',
                'complaint' => 'Monitor sering berkedip dan mati sendiri setelah menyala 10 menit.',
                'accessories' => 'Adaptor power',
                'est_days' => 3,
                'start_check' => true,
                'diagnosis' => [
                    'diagnosis' => 'Modul regulator daya internal tidak stabil saat panas.',
                    'damage_found' => 'Kapasitor filter board power melemah.',
                    'recommended_action' => 'Penggantian kapasitor dan penyolderan ulang soket daya.',
                ],
                'submit_diagnosis' => true,
                'fees' => [
                    ['item_name' => 'Jasa Servis Board Power Monitor', 'qty' => 1, 'unit_price' => 150000, 'description' => 'Perbaikan rangkaian regulator'],
                ],
                'prepare_approval' => true,
                'approval' => ['source' => ApprovalSource::ADMIN->value, 'status' => ApprovalStatus::APPROVED->value, 'note' => 'Disetujui pelanggan.'],
                'activities' => [
                    ['note' => 'Mengganti kapasitor filter dan uji nyala 1 jam.', 'duration_amount' => 90, 'duration_unit' => 'MINUTE'],
                ],
                'mark_done' => true,
                'ready_for_pickup' => true,
                'payments_at_pickup' => [
                    ['amount' => 150000, 'payment_type' => PaymentType::FINAL_PAYMENT->value, 'payment_method' => PaymentMethod::CASH->value, 'note' => 'Lunas tunai.'],
                ],
                'pickup' => 'Diserahkan kepada pelanggan bersama adaptor.',
                'review' => ['rating' => 1, 'resolution' => ReviewResolution::UNRESOLVED->value, 'admin_service' => AdminServiceRating::POOR->value, 'comment' => 'Di rumah monitor kembali berkedip setelah 30 menit dipakai, mohon dicek ulang.'],
            ],

            // 1 DITOLAK_PELANGGAN bulan ini
            [
                'period' => 'this_month', 'slot' => 2, 'slots' => 22,
                'owner' => 'admin2', 'technician' => 'teknisi2',
                'customer' => $customers[11],
                'device' => ['device_type' => 'Laptop', 'brand' => 'Apple', 'model' => 'MacBook Air M1', 'serial_number' => 'SN-APL-M1011'],
                'service_type' => 'Perbaikan',
                'complaint' => 'Tumpahan kopi pada area keyboard, unit langsung mati.',
                'accessories' => 'Unit saja',
                'est_days' => 6,
                'start_check' => true,
                'diagnosis' => [
                    'diagnosis' => 'Korosi meluas pada logic board dan jalur sensor baterai.',
                    'damage_found' => 'Oksidasi berat di sekitar IC PMIC.',
                    'recommended_action' => 'Ultrasonic cleaning dan perbaikan mikro-solder logic board.',
                ],
                'submit_diagnosis' => true,
                'fees' => [
                    ['item_name' => 'Jasa Cleaning & Perbaikan Logic Board Water Damage', 'qty' => 1, 'unit_price' => 480000, 'description' => 'Tingkat kesulitan tinggi'],
                ],
                'prepare_approval' => true,
                'approval' => ['source' => ApprovalSource::ADMIN->value, 'status' => ApprovalStatus::REJECTED->value, 'note' => 'Pelanggan memutuskan tidak melanjutkan perbaikan.'],
            ],

            // 1 DIBATALKAN bulan ini
            [
                'period' => 'this_month', 'slot' => 3, 'slots' => 22,
                'owner' => 'admin2', 'technician' => 'teknisi1',
                'customer' => $customers[12],
                'device' => ['device_type' => 'Printer', 'brand' => 'Canon', 'model' => 'PIXMA G2010', 'serial_number' => 'SN-CNN-20112'],
                'service_type' => 'Perbaikan',
                'complaint' => 'Kertas sering macet di roller penarik belakang.',
                'accessories' => 'Kabel power',
                'est_days' => 2,
                'start_check' => true,
                'diagnosis' => [
                    'diagnosis' => 'Karet roller penarik kertas aus dan sensor kertas kotor.',
                    'damage_found' => 'Pickup roller licin.',
                    'recommended_action' => 'Ganti karet roller dan bersihkan sensor.',
                ],
                'submit_diagnosis' => true,
                'fees' => [
                    ['item_name' => 'Jasa Penggantian Roller Penarik Kertas', 'qty' => 1, 'unit_price' => 125000, 'description' => 'Pembersihan jalur kertas'],
                ],
                'prepare_approval' => true,
                'cancel_after_estimate' => 'Pelanggan membatalkan tiket karena unit dibutuhkan mendadak di kantor.',
            ],

            // 1 CLAIM_GARANSI bulan ini (dialihkan dari DICEK via TicketAssignmentService)
            [
                'period' => 'this_month', 'slot' => 4, 'slots' => 22,
                'owner' => 'admin1', 'technician' => 'teknisi1',
                'customer' => $customers[13],
                'device' => ['device_type' => 'Laptop', 'brand' => 'Lenovo', 'model' => 'LOQ 15IRX9', 'serial_number' => 'SN-LNV-15013'],
                'service_type' => 'Pemeriksaan',
                'complaint' => 'Baterai tidak mengisi di atas 55% padahal adaptor normal.',
                'accessories' => 'Charger 170W, nota pembelian',
                'est_days' => 10,
                'start_check' => true,
                'transfer_warranty' => 'Perangkat masih dalam masa garansi resmi Lenovo Premium Care 2 tahun',
                'claim_activity' => [
                    'note' => 'Tiket garansi resmi terdaftar dan perangkat diserahkan ke Lenovo Authorized Service.',
                    'duration_amount' => 45,
                    'duration_unit' => 'MINUTE',
                ],
            ],

            // 2 MENUNGGU_DIAMBIL (1 LUNAS siap pickup, 1 SEBAGIAN)
            [
                'period' => 'this_month', 'slot' => 5, 'slots' => 22,
                'owner' => 'admin1', 'technician' => 'teknisi1',
                'customer' => $customers[14],
                'device' => ['device_type' => 'Laptop', 'brand' => 'Asus', 'model' => 'ROG Zephyrus G14', 'serial_number' => 'SN-ASUS-G1414'],
                'service_type' => 'Maintenance',
                'complaint' => 'Suhu prosesor menembus 95 derajat dan kipas kanan berisik.',
                'accessories' => 'Charger, sleeve',
                'est_days' => 2,
                'dp_amount' => 150000, 'dp_method' => PaymentMethod::TRANSFER->value,
                'start_check' => true,
                'diagnosis' => [
                    'diagnosis' => 'Liquid metal mengering sebagian dan bearing kipas kanan aus.',
                    'damage_found' => 'Kipas GPU bergetar keras.',
                    'recommended_action' => 'Ganti kipas kanan dan repaste pendingin CPU/GPU.',
                ],
                'submit_diagnosis' => true,
                'components' => [
                    ['item_name' => 'Cooling Fan GPU ROG G14', 'qty' => 1, 'description' => 'Kipas pengganti sisi kanan'],
                ],
                'fees' => [
                    ['item_name' => 'Jasa Repaste & Penggantian Kipas Gaming', 'qty' => 1, 'unit_price' => 400000, 'description' => 'Termasuk uji suhu beban penuh'],
                ],
                'prepare_approval' => true,
                'approval' => ['source' => ApprovalSource::ADMIN->value, 'status' => ApprovalStatus::APPROVED->value, 'note' => 'Disetujui via WhatsApp.'],
                'activities' => [
                    ['note' => 'Membersihkan heatsink, mengganti kipas kanan, dan uji suhu stabil di 74C.', 'duration_amount' => 2, 'duration_unit' => 'HOUR'],
                ],
                'mark_done' => true,
                'payments' => [
                    ['amount' => 250000, 'payment_type' => PaymentType::FINAL_PAYMENT->value, 'payment_method' => PaymentMethod::TRANSFER->value, 'note' => 'Pelunasan via transfer sebelum diambil.'],
                ],
                'ready_for_pickup' => true,
            ],
            [
                'period' => 'this_month', 'slot' => 6, 'slots' => 22,
                'owner' => 'admin2', 'technician' => 'teknisi2',
                'customer' => $customers[15],
                'device' => ['device_type' => 'PC', 'brand' => 'HP', 'model' => 'ProDesk 400 G7', 'serial_number' => 'SN-HP-40015'],
                'service_type' => 'Instalasi',
                'complaint' => 'Upgrade RAM dan instalasi ulang Windows serta paket aplikasi kantor.',
                'accessories' => 'Kabel power',
                'est_days' => 2,
                'dp_amount' => 100000, 'dp_method' => PaymentMethod::CASH->value,
                'start_check' => true,
                'diagnosis' => [
                    'diagnosis' => 'Slot RAM kedua kosong dan sistem operasi banyak berkas korup.',
                    'damage_found' => 'Tidak ada kerusakan fisik.',
                    'recommended_action' => 'Tambah RAM DDR4 8GB dan instal bersih sistem operasi.',
                ],
                'submit_diagnosis' => true,
                'components' => [
                    ['item_name' => 'RAM DDR4 8GB 3200MHz', 'qty' => 1, 'description' => 'Tambahan dual-channel'],
                ],
                'fees' => [
                    ['item_name' => 'Jasa Upgrade RAM & Instalasi Sistem', 'qty' => 1, 'unit_price' => 275000, 'description' => 'Konfigurasi jaringan dan driver'],
                ],
                'prepare_approval' => true,
                'approval' => ['source' => ApprovalSource::ADMIN->value, 'status' => ApprovalStatus::APPROVED->value, 'note' => 'Setuju dikerjakan.'],
                'activities' => [
                    ['note' => 'Pemasangan RAM 8GB, instalasi Windows, dan verifikasi dual-channel.', 'duration_amount' => 2, 'duration_unit' => 'HOUR'],
                ],
                'mark_done' => true,
                'ready_for_pickup' => true,
            ],

            // 2 SELESAI (menunggu Admin menandai siap diambil)
            [
                'period' => 'this_month', 'slot' => 7, 'slots' => 22,
                'owner' => 'admin1', 'technician' => 'teknisi1',
                'customer' => $customers[16],
                'device' => ['device_type' => 'Laptop', 'brand' => 'MSI', 'model' => 'Modern 14 C12M', 'serial_number' => 'SN-MSI-14016'],
                'service_type' => 'Perbaikan',
                'complaint' => 'Port USB-C untuk pengisian daya longgar dan putus nyambung.',
                'accessories' => 'Adaptor 65W',
                'est_days' => 3,
                'start_check' => true,
                'diagnosis' => [
                    'diagnosis' => 'Pin solder konektor USB-C pada board retak.',
                    'damage_found' => 'Konektor daya USB-C aus.',
                    'recommended_action' => 'Ganti port USB-C dan perkuat jalur solder.',
                ],
                'submit_diagnosis' => true,
                'components' => [
                    ['item_name' => 'Konektor Port USB-C 24-pin', 'qty' => 1, 'description' => 'Port daya pengganti'],
                ],
                'fees' => [
                    ['item_name' => 'Jasa Penggantian Port USB-C SMD', 'qty' => 1, 'unit_price' => 300000, 'description' => 'Pengerjaan mikro-solder'],
                ],
                'prepare_approval' => true,
                'approval' => ['source' => ApprovalSource::ADMIN->value, 'status' => ApprovalStatus::APPROVED->value, 'note' => 'Pelanggan setuju.'],
                'activities' => [
                    ['note' => 'Melepas port lama dan menyolder konektor USB-C baru.', 'duration_amount' => 2, 'duration_unit' => 'HOUR'],
                    ['note' => 'Pengujian daya 65W dan transfer data selama 30 menit stabil.', 'duration_amount' => 30, 'duration_unit' => 'MINUTE'],
                ],
                'mark_done' => true,
                'payments' => [
                    ['amount' => 150000, 'payment_type' => PaymentType::PAYMENT->value, 'payment_method' => PaymentMethod::TRANSFER->value, 'note' => 'Pembayaran sebagian via transfer.'],
                ],
            ],
            [
                'period' => 'this_month', 'slot' => 8, 'slots' => 22,
                'owner' => 'admin2', 'technician' => 'teknisi2',
                'customer' => $customers[17],
                'device' => ['device_type' => 'Printer', 'brand' => 'Brother', 'model' => 'DCP-T420W', 'serial_number' => 'SN-BRT-42017'],
                'service_type' => 'Perbaikan',
                'complaint' => 'Wi-Fi printer tidak terdeteksi dan indikator tinta berkedip terus.',
                'accessories' => 'Kabel power',
                'est_days' => 3,
                'start_check' => true,
                'diagnosis' => [
                    'diagnosis' => 'Absorber counter penuh dan modul Wi-Fi perlu reset firmware.',
                    'damage_found' => 'Ink absorber penuh 100%.',
                    'recommended_action' => 'Pembersihan busa pembuangan, reset counter, dan update firmware.',
                ],
                'submit_diagnosis' => true,
                'fees' => [
                    ['item_name' => 'Jasa Reset Ink Absorber & Konfigurasi Wi-Fi', 'qty' => 1, 'unit_price' => 225000, 'description' => 'Termasuk uji cetak nirkabel'],
                ],
                'prepare_approval' => true,
                'approval' => ['source' => ApprovalSource::ADMIN->value, 'status' => ApprovalStatus::APPROVED->value, 'note' => 'Pelanggan setuju.'],
                'activities' => [
                    ['note' => 'Membersihkan pad pembuangan tinta, reset counter, dan uji cetak Wi-Fi.', 'duration_amount' => 100, 'duration_unit' => 'MINUTE'],
                ],
                'mark_done' => true,
            ],

            // 2 MENUNGGU_SPAREPART
            [
                'period' => 'this_month', 'slot' => 9, 'slots' => 22,
                'owner' => 'admin1', 'technician' => 'teknisi1',
                'customer' => $customers[18],
                'device' => ['device_type' => 'Laptop', 'brand' => 'Acer', 'model' => 'Swift 3 SF314', 'serial_number' => 'SN-ACR-31418'],
                'service_type' => 'Perbaikan',
                'complaint' => 'Layar retak di sudut kiri bawah akibat terjatuh dari meja.',
                'accessories' => 'Charger, tas',
                'est_days' => 5,
                'start_check' => true,
                'diagnosis' => [
                    'diagnosis' => 'Panel LCD IPS 14 inci pecah dan menampilkan bercak hitam.',
                    'damage_found' => 'Panel 30-pin eDP retak.',
                    'recommended_action' => 'Penggantian panel LCD IPS 14 inci FHD.',
                ],
                'submit_diagnosis' => true,
                'components' => [
                    ['item_name' => 'Panel LCD 14" IPS FHD Slim 30-pin', 'qty' => 1, 'description' => 'Pemesanan pemasok lokal'],
                ],
                'fees' => [
                    ['item_name' => 'Jasa Penggantian Panel LCD 14 Inci', 'qty' => 1, 'unit_price' => 350000, 'description' => 'Termasuk pengecekan kabel fleksibel'],
                ],
                'prepare_approval' => true,
                'approval' => ['source' => ApprovalSource::ADMIN->value, 'status' => ApprovalStatus::APPROVED->value, 'note' => 'Pelanggan setuju menunggu komponen.'],
                'activities_before_wait' => [
                    ['note' => 'Melepas bezel dan panel retak, memastikan soket eDP tidak rusak.', 'duration_amount' => 45, 'duration_unit' => 'MINUTE'],
                ],
                'wait_component' => [
                    'note' => 'Menunggu pengiriman Panel LCD 14 inci IPS FHD dari pemasok.',
                    'duration_amount' => 3,
                    'duration_unit' => 'DAY',
                ],
            ],
            [
                'period' => 'this_month', 'slot' => 10, 'slots' => 22,
                'owner' => 'admin2', 'technician' => 'teknisi2',
                'customer' => $customers[19],
                'device' => ['device_type' => 'Laptop', 'brand' => 'HP', 'model' => 'EliteBook 840 G6', 'serial_number' => 'SN-HP-84019'],
                'service_type' => 'Perbaikan',
                'complaint' => 'Baterai menggembung dan laptop mati langsung bila charger dicabut.',
                'accessories' => 'Charger original',
                'est_days' => 4,
                'dp_amount' => 100000, 'dp_method' => PaymentMethod::QRIS->value,
                'start_check' => true,
                'diagnosis' => [
                    'diagnosis' => 'Sel baterai lithium-polymer menggembung dan tidak menyimpan daya.',
                    'damage_found' => 'Baterai SS03XL rusak.',
                    'recommended_action' => 'Lepas baterai lama dan pasang baterai baru original.',
                ],
                'submit_diagnosis' => true,
                'components' => [
                    ['item_name' => 'Baterai Laptop HP SS03XL Original', 'qty' => 1, 'description' => 'Kapasitas 50Wh'],
                ],
                'fees' => [
                    ['item_name' => 'Jasa Penggantian Baterai & Kalibrasi Daya', 'qty' => 1, 'unit_price' => 200000, 'description' => 'Termasuk pembersihan ruang baterai'],
                ],
                'prepare_approval' => true,
                'approval' => ['source' => ApprovalSource::ADMIN->value, 'status' => ApprovalStatus::APPROVED->value, 'note' => 'Disetujui pelanggan.'],
                'activities_before_wait' => [
                    ['note' => 'Melepas baterai yang menggembung dengan aman agar tidak menekan trackpad.', 'duration_amount' => 30, 'duration_unit' => 'MINUTE'],
                ],
                'wait_component' => [
                    'note' => 'Menunggu stok baterai SS03XL dari gudang distributor.',
                    'duration_amount' => 2,
                    'duration_unit' => 'DAY',
                ],
            ],

            // 3 PROSES (1 siklus revisi APP-1->APP-2, 1 approval tracking publik, 1 resume dari menunggu komponen)
            [
                'period' => 'this_month', 'slot' => 11, 'slots' => 22,
                'owner' => 'admin1', 'technician' => 'teknisi1',
                'customer' => $customers[20],
                'device' => ['device_type' => 'Laptop', 'brand' => 'Lenovo', 'model' => 'Yoga Slim 7', 'serial_number' => 'SN-LNV-70020'],
                'service_type' => 'Perbaikan',
                'complaint' => 'Audio tidak keluar dari speaker maupun jack headphone setelah update.',
                'accessories' => 'Charger USB-C',
                'est_days' => 4,
                'dp_amount' => 100000, 'dp_method' => PaymentMethod::TRANSFER->value,
                'start_check' => true,
                'diagnosis' => [
                    'diagnosis' => 'IC codec audio mengalami gangguan dan konektor speaker longgar.',
                    'damage_found' => 'Codec Realtek tidak terdeteksi di sistem.',
                    'recommended_action' => 'Rework IC codec audio dan pengujian jalur speaker.',
                ],
                'submit_diagnosis' => true,
                'components' => [
                    ['item_name' => 'IC Audio Codec ALC287', 'qty' => 1, 'description' => 'Chip audio board'],
                ],
                'fees' => [
                    ['item_name' => 'Jasa Perbaikan Jalur & IC Audio Motherboard', 'qty' => 1, 'unit_price' => 400000, 'description' => 'Estimasi awal mikro-solder'],
                ],
                'prepare_approval' => true,
                'revision' => [
                    'request_note' => 'Pelanggan meminta opsi perbaikan tanpa penggantian speaker baru.',
                    'revised_fee' => [
                        'item_name' => 'Jasa Rework IC Audio & Uji Jalur Speaker',
                        'qty' => 1,
                        'unit_price' => 325000,
                        'description' => 'Revisi biaya jasa sesuai permintaan pelanggan',
                    ],
                ],
                'approval' => ['source' => ApprovalSource::ADMIN->value, 'status' => ApprovalStatus::APPROVED->value, 'note' => 'Pelanggan menyetujui estimasi revisi APP-2.'],
                'activities' => [
                    ['note' => 'Membongkar motherboard dan melakukan pengukuran impedansi jalur codec.', 'duration_amount' => 90, 'duration_unit' => 'MINUTE'],
                ],
            ],
            [
                'period' => 'this_month', 'slot' => 12, 'slots' => 22,
                'owner' => 'admin2', 'technician' => 'teknisi2',
                'customer' => $customers[21],
                'device' => ['device_type' => 'PC', 'brand' => 'Rakitan', 'model' => 'Ryzen 5 Workstation', 'serial_number' => 'SN-PC-R5021'],
                'service_type' => 'Perbaikan',
                'complaint' => 'PC menyala tetapi tidak tampil gambar di monitor, LED DRAM menyala.',
                'accessories' => 'Unit CPU saja',
                'est_days' => 3,
                'start_check' => true,
                'diagnosis' => [
                    'diagnosis' => 'Satu keping RAM rusak dan BIOS motherboard perlu pembaruan.',
                    'damage_found' => 'RAM slot B2 gagal POST.',
                    'recommended_action' => 'Ganti keping RAM 16GB dan update BIOS versi stabil.',
                ],
                'submit_diagnosis' => true,
                'components' => [
                    ['item_name' => 'RAM DDR4 16GB 3200MHz', 'qty' => 1, 'description' => 'Pengganti modul rusak'],
                ],
                'fees' => [
                    ['item_name' => 'Jasa Troubleshooting RAM & Update BIOS', 'qty' => 1, 'unit_price' => 250000, 'description' => 'Termasuk uji memtest'],
                ],
                'prepare_approval' => true,
                'approval' => ['source' => ApprovalSource::CUSTOMER_TRACKING->value, 'status' => ApprovalStatus::APPROVED->value, 'note' => 'Setuju dikerjakan, mohon kabari bila selesai.'],
                'activities' => [
                    ['note' => 'Membersihkan slot DIMM, memasang RAM pengganti, dan menjalankan memtest.', 'duration_amount' => 75, 'duration_unit' => 'MINUTE'],
                ],
                'payments' => [
                    ['amount' => 150000, 'payment_type' => PaymentType::PAYMENT->value, 'payment_method' => PaymentMethod::QRIS->value, 'note' => 'Pembayaran sebagian via QRIS.'],
                ],
            ],
            [
                'period' => 'this_month', 'slot' => 13, 'slots' => 22,
                'owner' => 'admin1', 'technician' => 'teknisi2',
                'customer' => $customers[1], // Pelanggan berulang (histori servis ke-2)
                'device' => ['device_type' => 'Printer', 'brand' => 'HP', 'model' => 'LaserJet Pro M15w', 'serial_number' => 'SN-HP-M1522'],
                'service_type' => 'Perbaikan',
                'complaint' => 'Hasil cetak laser berbayang dan kertas keluar agak kusut.',
                'accessories' => 'Kabel power',
                'est_days' => 4,
                'start_check' => true,
                'diagnosis' => [
                    'diagnosis' => 'Fuser film sleeve robek di bagian tepi kanan.',
                    'damage_found' => 'Lapisan teflon fuser terkelupas.',
                    'recommended_action' => 'Penggantian fuser film sleeve dan pelumasan grease khusus.',
                ],
                'submit_diagnosis' => true,
                'components' => [
                    ['item_name' => 'Fuser Film Sleeve HP M15w', 'qty' => 1, 'description' => 'Komponen pemanas toner'],
                ],
                'fees' => [
                    ['item_name' => 'Jasa Penggantian Fuser Film & Pembersihan Roller', 'qty' => 1, 'unit_price' => 280000, 'description' => 'Termasuk uji cetak 20 lembar'],
                ],
                'prepare_approval' => true,
                'approval' => ['source' => ApprovalSource::ADMIN->value, 'status' => ApprovalStatus::APPROVED->value, 'note' => 'Pelanggan setuju.'],
                'activities_before_wait' => [
                    ['note' => 'Membongkar unit fuser dan melepas sleeve yang robek.', 'duration_amount' => 50, 'duration_unit' => 'MINUTE'],
                ],
                'wait_component' => [
                    'note' => 'Menunggu fuser film sleeve tiba dari pemasok sparepart printer.',
                    'duration_amount' => 1,
                    'duration_unit' => 'DAY',
                ],
                'resume_from_wait' => true,
                'activities' => [
                    ['note' => 'Memasang fuser film baru dengan grease termal dan merakit kembali unit.', 'duration_amount' => 80, 'duration_unit' => 'MINUTE'],
                ],
            ],

            // 2 MENUNGGU_PERSETUJUAN (siap diuji approval oleh Admin maupun lewat halaman tracking)
            [
                'period' => 'this_month', 'slot' => 14, 'slots' => 22,
                'owner' => 'admin1', 'technician' => 'teknisi1',
                'customer' => $customers[22],
                'device' => ['device_type' => 'Laptop', 'brand' => 'Asus', 'model' => 'TUF Gaming F15', 'serial_number' => 'SN-ASUS-F1523'],
                'service_type' => 'Perbaikan',
                'complaint' => 'Wi-Fi sering hilang tiba-tiba dan Bluetooth tidak muncul di Device Manager.',
                'accessories' => 'Charger 200W, tas',
                'est_days' => 3,
                'start_check' => true,
                'diagnosis' => [
                    'diagnosis' => 'Kartu Wi-Fi M.2 bawaan tidak stabil ketika suhu SSD di bawahnya meningkat.',
                    'damage_found' => 'Modul MediaTek Wi-Fi 6 sering disconnect.',
                    'recommended_action' => 'Ganti kartu Wi-Fi ke Intel AX210 dan pasang thermal pad.',
                ],
                'submit_diagnosis' => true,
                'components' => [
                    ['item_name' => 'Wi-Fi Card Intel AX210 M.2', 'qty' => 1, 'description' => 'Pengganti kartu jaringan nirkabel'],
                ],
                'fees' => [
                    ['item_name' => 'Jasa Penggantian Wi-Fi Card & Instal Driver', 'qty' => 1, 'unit_price' => 175000, 'description' => 'Termasuk pemasangan thermal pad'],
                ],
                'prepare_approval' => true,
            ],
            [
                'period' => 'this_month', 'slot' => 15, 'slots' => 22,
                'owner' => 'admin2', 'technician' => 'teknisi2',
                'customer' => $customers[23],
                'device' => ['device_type' => 'Laptop', 'brand' => 'Dell', 'model' => 'Latitude 7400', 'serial_number' => 'SN-DLL-74024'],
                'service_type' => 'Maintenance',
                'complaint' => 'Laptop cepat panas saat rapat daring dan baterai cepat habis.',
                'accessories' => 'Charger original',
                'est_days' => 2,
                'dp_amount' => 50000, 'dp_method' => PaymentMethod::QRIS->value,
                'start_check' => true,
                'diagnosis' => [
                    'diagnosis' => 'Saluran udara heatsink tersumbat debu tebal dan thermal paste mengeras.',
                    'damage_found' => 'Thermal paste kering; kesehatan baterai masih 78%.',
                    'recommended_action' => 'Pembersihan total sistem pendingin dan optimasi profil daya.',
                ],
                'submit_diagnosis' => true,
                'components' => [
                    ['item_name' => 'Thermal Paste Arctic MX-4', 'qty' => 1, 'description' => 'Pasta termal performa tinggi'],
                ],
                'fees' => [
                    ['item_name' => 'Jasa Cleaning Total & Repaste', 'qty' => 1, 'unit_price' => 150000, 'description' => 'Pembersihan kipas dan heatsink'],
                    ['item_name' => 'Optimasi Sistem & Update BIOS', 'qty' => 1, 'unit_price' => 100000, 'description' => 'Penyetelan profil daya'],
                ],
                'prepare_approval' => true,
            ],

            // 2 MENUNGGU_REVIEW_ADMIN (1 murni baru diajukan teknisi, 1 sudah ada item pending siap prepare)
            [
                'period' => 'this_month', 'slot' => 16, 'slots' => 22,
                'owner' => 'admin1', 'technician' => 'teknisi1',
                'customer' => $customers[24],
                'device' => ['device_type' => 'Laptop', 'brand' => 'Lenovo', 'model' => 'IdeaPad Slim 5', 'serial_number' => 'SN-LNV-50025'],
                'service_type' => 'Perbaikan',
                'complaint' => 'Webcam tidak terdeteksi dan mikrofon internal tidak menangkap suara.',
                'accessories' => 'Unit + charger',
                'est_days' => 3,
                'start_check' => true,
                'diagnosis' => [
                    'diagnosis' => 'Kabel fleksibel kamera di area engsel putus sebagian.',
                    'damage_found' => 'Kabel modul kamera-mikrofon terputus.',
                    'recommended_action' => 'Penggantian kabel fleksibel kamera/LCD.',
                ],
                'submit_diagnosis' => true,
            ],
            [
                'period' => 'this_month', 'slot' => 17, 'slots' => 22,
                'owner' => 'admin2', 'initial_technician' => 'teknisi1', 'technician' => 'teknisi2',
                'customer' => $customers[2], // Pelanggan berulang
                'device' => ['device_type' => 'Monitor', 'brand' => 'Dell', 'model' => 'UltraSharp U2422H', 'serial_number' => 'SN-DLL-24226'],
                'service_type' => 'Perbaikan',
                'complaint' => 'Port DisplayPort tidak mengeluarkan sinyal, hanya HDMI yang berfungsi.',
                'accessories' => 'Kabel power, kabel DisplayPort',
                'est_days' => 3,
                'transfer_technician' => [
                    'to' => 'teknisi2',
                    'reason' => 'Teknisi sebelumnya menangani antrean motherboard prioritas',
                ],
                'start_check' => true,
                'diagnosis' => [
                    'diagnosis' => 'Pin soket DisplayPort bengkok di dalam konektor board utama.',
                    'damage_found' => 'Konektor DisplayPort rusak fisik.',
                    'recommended_action' => 'Penggantian soket DisplayPort pada mainboard monitor.',
                ],
                'submit_diagnosis' => true,
                'components' => [
                    ['item_name' => 'Soket DisplayPort Female SMD', 'qty' => 1, 'description' => 'Konektor pengganti'],
                ],
                'fees' => [
                    ['item_name' => 'Jasa Penggantian Port DisplayPort Monitor', 'qty' => 1, 'unit_price' => 220000, 'description' => 'Pengerjaan solder presisi'],
                ],
            ],

            // 2 DICEK (1 sudah punya diagnosis DRAFT, 1 baru mulai pemeriksaan hasil alih teknisi)
            [
                'period' => 'this_month', 'slot' => 18, 'slots' => 22,
                'owner' => 'admin1', 'technician' => 'teknisi1',
                'customer' => $customers[3], // Pelanggan berulang
                'device' => ['device_type' => 'Laptop', 'brand' => 'Acer', 'model' => 'Aspire 5 A514', 'serial_number' => 'SN-ACR-51427'],
                'service_type' => 'Perbaikan',
                'complaint' => 'Layar berkedip saat sudut bukaan layar diubah-ubah.',
                'accessories' => 'Charger original',
                'est_days' => 3,
                'start_check' => true,
                'diagnosis' => [
                    'diagnosis' => 'Dugaan awal kabel fleksibel eDP terjepit di engsel kiri, masih dicek lanjutan.',
                    'damage_found' => 'Kabel eDP sedikit terkelupas.',
                    'recommended_action' => 'Konfirmasi kondisi soket panel sebelum diajukan ke Admin.',
                ],
                'submit_diagnosis' => false,
            ],
            [
                'period' => 'this_month', 'slot' => 19, 'slots' => 22,
                'owner' => 'admin2', 'initial_technician' => null, 'technician' => 'teknisi2',
                'customer' => $customers[4], // Pelanggan berulang
                'device' => ['device_type' => 'PC', 'brand' => 'Lenovo', 'model' => 'ThinkCentre M720q', 'serial_number' => 'SN-LNV-72028'],
                'service_type' => 'Pemeriksaan',
                'complaint' => 'Mini PC tidak mendeteksi SSD saat dinyalakan dan langsung masuk BIOS.',
                'accessories' => 'Adaptor 65W',
                'est_days' => 2,
                'transfer_technician' => [
                    'to' => 'teknisi2',
                    'reason' => 'Penugasan awal ke teknisi spesialis PC dan penyimpanan',
                ],
                'start_check' => true,
            ],

            // 2 MASUK (1 belum ditugaskan + DP, 1 sudah ditugaskan teknisi siap Mulai Pemeriksaan)
            [
                'period' => 'this_month', 'slot' => 20, 'slots' => 22,
                'owner' => 'admin1', 'technician' => null,
                'customer' => $customers[5], // Pelanggan berulang
                'device' => ['device_type' => 'Laptop', 'brand' => 'Asus', 'model' => 'ExpertBook B1', 'serial_number' => 'SN-ASUS-B1029'],
                'service_type' => 'Instalasi',
                'complaint' => 'Permintaan upgrade SSD 1TB dan instalasi sistem operasi serta aplikasi kerja.',
                'accessories' => 'Charger, tas kantor',
                'est_days' => 2,
                'dp_amount' => 50000, 'dp_method' => PaymentMethod::CASH->value,
            ],
            [
                'period' => 'this_month', 'slot' => 21, 'slots' => 22,
                'owner' => 'admin2', 'technician' => 'teknisi2',
                'customer' => $customers[6], // Pelanggan berulang
                'device' => ['device_type' => 'Printer', 'brand' => 'Epson', 'model' => 'L5290 Wi-Fi ADF', 'serial_number' => 'SN-EPS-52930'],
                'service_type' => 'Maintenance',
                'complaint' => 'Scanner ADF sering menarik 2 lembar kertas sekaligus dan bunyi berderit.',
                'accessories' => 'Kabel power',
                'est_days' => 3,
            ],
        ];
    }
}
