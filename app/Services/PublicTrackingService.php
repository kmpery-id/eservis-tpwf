<?php

namespace App\Services;

use App\Enums\ApprovalStatus;
use App\Enums\ItemType;
use App\Enums\ServiceStatus;
use App\Models\Payment;
use App\Models\Service;
use App\Models\ServiceActivity;
use App\Models\ServiceActivityPhoto;
use App\Models\ServiceItem;
use App\Models\ServiceStatusHistory;
use App\Support\Phone;

class PublicTrackingService
{
    /**
     * Label status khusus tampilan publik (identik `publicStatusLabels` di TrackingPage.tsx).
     *
     * @var array<string, string>
     */
    public const array PUBLIC_STATUS_LABELS = [
        'MASUK' => 'Service Diterima',
        'DICEK' => 'Sedang Diperiksa',
        'MENUNGGU_REVIEW_ADMIN' => 'Hasil Pemeriksaan Direview',
        'MENUNGGU_PERSETUJUAN' => 'Menunggu Konfirmasi',
        'PROSES' => 'Sedang Dikerjakan',
        'MENUNGGU_SPAREPART' => 'Menunggu Komponen',
        'SELESAI' => 'Pengerjaan Selesai',
        'MENUNGGU_DIAMBIL' => 'Siap Diambil',
        'DIAMBIL' => 'Sudah Diambil',
        'DITOLAK_PELANGGAN' => 'Service Tidak Dilanjutkan',
        'DIBATALKAN' => 'Dibatalkan',
        'CLAIM_GARANSI' => 'Claim Garansi',
    ];

    /**
     * 6 tahap publik berurutan (identik `publicSteps` di TrackingPage.tsx).
     *
     * @var list<array{status: string, label: string}>
     */
    public const array PUBLIC_STEPS = [
        ['status' => 'MASUK', 'label' => 'Diterima'],
        ['status' => 'DICEK', 'label' => 'Dicek Teknisi'],
        ['status' => 'MENUNGGU_PERSETUJUAN', 'label' => 'Menunggu Konfirmasi'],
        ['status' => 'PROSES', 'label' => 'Dalam Proses'],
        ['status' => 'MENUNGGU_DIAMBIL', 'label' => 'Siap Diambil'],
        ['status' => 'DIAMBIL', 'label' => 'Selesai'],
    ];

    /**
     * Pemetaan status internal ke indeks langkah publik (0..5).
     *
     * @var array<string, int>
     */
    private const array STEP_INDEX_BY_STATUS = [
        'MASUK' => 0,
        'DICEK' => 1,
        'MENUNGGU_REVIEW_ADMIN' => 1,
        'MENUNGGU_PERSETUJUAN' => 2,
        'PROSES' => 3,
        'MENUNGGU_SPAREPART' => 3,
        'CLAIM_GARANSI' => 3,
        'SELESAI' => 3,
        'MENUNGGU_DIAMBIL' => 4,
        'DIAMBIL' => 5,
    ];

    /**
     * @var array<string, string>
     */
    public const array ACTIVITY_TYPE_BY_STEP = [
        'MASUK' => 'INTAKE',
        'PROSES' => 'WORK_PROGRESS',
        'DIAMBIL' => 'HANDOVER',
    ];

    public function __construct(
        private readonly ApprovalService $approvalService,
    ) {}

    public function findByCode(string $serviceCode): ?Service
    {
        $trimmed = trim($serviceCode);
        if ($trimmed === '') {
            return null;
        }

        return Service::query()
            ->with([
                'customer',
                'device',
                'items' => fn ($query) => $query->orderBy('created_at')->orderBy('id'),
                'payments' => fn ($query) => $query->orderBy('paid_at')->orderBy('id'),
                'statusHistory' => fn ($query) => $query->orderBy('created_at')->orderBy('id'),
                'activities' => fn ($query) => $query
                    ->with([
                        'creator:id,role',
                        'photos' => fn ($photoQuery) => $photoQuery->orderBy('id'),
                    ])
                    ->orderBy('created_at')
                    ->orderBy('id'),
                'diagnoses' => fn ($query) => $query->orderBy('created_at')->orderBy('id'),
                'review',
            ])
            ->where('service_code', $trimmed)
            ->first();
    }

    public function isPublicTokenValid(?Service $service, ?string $token): bool
    {
        if ($service === null || $token === null || $token === '') {
            return false;
        }

        $stored = (string) ($service->public_token ?? '');
        if ($stored === '') {
            return false;
        }

        return hash_equals($stored, $token);
    }

    public function isPhoneValid(?Service $service, ?string $phone): bool
    {
        if ($service === null || $phone === null || trim($phone) === '') {
            return false;
        }

        $normalizedInput = Phone::normalize($phone);
        $stored = (string) ($service->customer?->normalized_phone ?? '');

        if ($normalizedInput === '' || $stored === '') {
            return false;
        }

        return hash_equals($stored, $normalizedInput);
    }

    /**
     * Susun payload publik setara `publicServicePayload` di server.ts tanpa membocorkan
     * ID internal staf, nama/username staf, token publik tiket, atau harga komponen.
     *
     * @return array<string, mixed>
     */
    public function payload(Service $service): array
    {
        $service->loadMissing([
            'customer',
            'device',
            'items' => fn ($query) => $query->orderBy('created_at')->orderBy('id'),
            'payments' => fn ($query) => $query->orderBy('paid_at')->orderBy('id'),
            'statusHistory' => fn ($query) => $query->orderBy('created_at')->orderBy('id'),
            'activities' => fn ($query) => $query
                ->with([
                    'creator:id,role',
                    'photos' => fn ($photoQuery) => $photoQuery->orderBy('id'),
                ])
                ->orderBy('created_at')
                ->orderBy('id'),
            'review',
        ]);

        $business = [
            'name' => (string) config('business.name', 'E-Service TPWF'),
            'phone' => (string) config('business.phone', ''),
            'email' => (string) config('business.email', ''),
            'website' => (string) config('business.website', ''),
            'address' => (string) config('business.address', ''),
        ];

        $financialSummary = FinancialSummary::forService($service);

        $approvedServiceFees = $service->items
            ->filter(static fn (ServiceItem $item): bool => $item->item_type === ItemType::SERVICE && $item->approval_status === ApprovalStatus::APPROVED)
            ->values()
            ->map(static fn (ServiceItem $item): array => [
                'id' => $item->id,
                'itemName' => $item->item_name,
                'qty' => (int) $item->qty,
                'unitPrice' => (int) ($item->unit_price ?? 0),
                'subtotal' => (int) ($item->subtotal ?? 0),
            ])
            ->all();

        $approvedComponents = $service->items
            ->filter(static fn (ServiceItem $item): bool => $item->item_type === ItemType::COMPONENT && $item->approval_status === ApprovalStatus::APPROVED)
            ->values()
            ->map(static fn (ServiceItem $item): array => [
                'id' => $item->id,
                'itemName' => $item->item_name,
                'qty' => (int) $item->qty,
                'description' => $item->description,
            ])
            ->all();

        $transactions = $service->payments
            ->map(static fn (Payment $payment): array => [
                'id' => $payment->id,
                'amount' => (int) $payment->amount,
                'paymentType' => $payment->payment_type->value,
                'paymentMethod' => $payment->payment_method->value,
                'paidAt' => $payment->paid_at?->toIso8601String(),
            ])
            ->values()
            ->all();

        $pendingItems = $service->items
            ->filter(static fn (ServiceItem $item): bool => $item->approval_status === ApprovalStatus::PENDING)
            ->values();

        $pendingProposal = $service->status === ServiceStatus::MENUNGGU_PERSETUJUAN && $pendingItems->isNotEmpty()
            ? $this->approvalService->buildProposalSnapshot($service, $pendingItems)
            : null;

        $review = $service->review;
        $reviewPayload = $review !== null
            ? [
                'rating' => (int) $review->rating,
                'resolution' => $review->resolution?->value,
                'adminService' => $review->admin_service?->value,
                'comment' => (string) ($review->comment ?? ''),
                'createdAt' => $review->created_at?->toIso8601String(),
            ]
            : null;

        $waMessage = implode("\n", [
            "Halo, saya ingin bertanya tentang tiket {$service->service_code}.",
            "Nama: {$service->customer->name}",
            "Perangkat: {$service->device->device_type} {$service->device->brand} {$service->device->model}",
            'Status: '.str_replace('_', ' ', $service->status->value),
        ]);
        $waPhone = Phone::normalize($business['phone']);
        $whatsappUrl = 'https://wa.me/'.$waPhone.'?text='.rawurlencode($waMessage);

        $timeline = $service->statusHistory
            ->map(static fn (ServiceStatusHistory $entry): array => [
                'status' => $entry->status->value,
                'note' => $entry->note,
                'durationMinutes' => $entry->duration_minutes,
                'createdAt' => $entry->created_at?->toIso8601String(),
            ])
            ->values()
            ->all();

        $activities = $service->activities
            ->map(static fn (ServiceActivity $activity): array => [
                'id' => $activity->id,
                'activityType' => $activity->activity_type->value,
                'note' => $activity->note,
                'durationMinutes' => $activity->duration_minutes,
                'role' => $activity->creator?->role?->value ?? '',
                'createdAt' => $activity->created_at?->toIso8601String(),
                'photos' => $activity->photos
                    ->map(static fn (ServiceActivityPhoto $photo): array => [
                        'id' => $photo->id,
                        'mimeType' => $photo->mime_type,
                        'url' => route('photos.show', ['token' => $photo->public_token], false),
                    ])
                    ->values()
                    ->all(),
            ])
            ->values()
            ->all();

        return [
            'serviceCode' => $service->service_code,
            'customerName' => $service->customer->name,
            'deviceType' => $service->device->device_type,
            'brand' => $service->device->brand,
            'model' => $service->device->model,
            'complaint' => $service->complaint,
            'status' => $service->status->value,
            'receivedAt' => $service->received_at?->toIso8601String(),
            'estimatedCompletion' => $service->estimated_completion,
            'business' => $business,
            'paymentSummary' => [
                'serviceCost' => $financialSummary->serviceCost,
                'paid' => $financialSummary->paid,
                'remaining' => $financialSummary->remaining,
                'status' => $financialSummary->paymentStatus,
                'serviceFees' => $approvedServiceFees,
                'components' => $approvedComponents,
                'transactions' => $transactions,
            ],
            'canCustomerDecide' => $pendingProposal !== null,
            'pendingProposal' => $pendingProposal,
            'review' => $reviewPayload,
            'canReview' => $service->status === ServiceStatus::DIAMBIL && $reviewPayload === null,
            'whatsappUrl' => $whatsappUrl,
            'timeline' => $timeline,
            'activities' => $activities,
        ];
    }

    public static function publicStatusText(string $status): string
    {
        return self::PUBLIC_STATUS_LABELS[$status] ?? str_replace('_', ' ', $status);
    }

    /**
     * @param  list<array{status: string, note?: ?string, durationMinutes?: ?int, createdAt?: ?string}>  $timeline
     */
    public static function resolveStepIndex(string $status, array $timeline): int
    {
        if (array_key_exists($status, self::STEP_INDEX_BY_STATUS)) {
            return self::STEP_INDEX_BY_STATUS[$status];
        }

        $furthest = 0;
        foreach ($timeline as $entry) {
            $entryStatus = $entry['status'] ?? '';
            $mapped = self::STEP_INDEX_BY_STATUS[$entryStatus] ?? 0;
            if ($mapped > $furthest) {
                $furthest = $mapped;
            }
        }

        return $furthest;
    }

    public static function progressPercent(int $currentStepIndex): int
    {
        $totalSteps = count(self::PUBLIC_STEPS);
        $clamped = max(0, min($totalSteps - 1, $currentStepIndex));

        return (int) round((($clamped + 1) / $totalSteps) * 100);
    }
}
