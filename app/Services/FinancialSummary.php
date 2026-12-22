<?php

namespace App\Services;

use App\Enums\ApprovalStatus;
use App\Enums\ItemType;
use App\Enums\PaymentType;
use App\Models\Payment;
use App\Models\Service;
use App\Models\ServiceItem;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

final readonly class FinancialSummary
{
    public const string COST_SOURCE_APPROVED = 'APPROVED';

    public const string COST_SOURCE_ESTIMATE = 'ESTIMATE';

    public const string STATUS_BELUM_BAYAR = 'BELUM_BAYAR';

    public const string STATUS_SEBAGIAN = 'SEBAGIAN';

    public const string STATUS_LUNAS = 'LUNAS';

    public const string STATUS_TANPA_BIAYA = 'TANPA_BIAYA';

    /**
     * @var list<string>
     */
    public const array PAYMENT_STATUSES = [
        self::STATUS_BELUM_BAYAR,
        self::STATUS_SEBAGIAN,
        self::STATUS_LUNAS,
        self::STATUS_TANPA_BIAYA,
    ];

    public function __construct(
        public int $estimatedCost,
        public int $approvedServiceCost,
        public string $costSource,
        public int $serviceCost,
        public int $paid,
        public int $remaining,
        public int $overpaid,
        public bool $noCharge,
        public string $paymentStatus,
    ) {}

    /**
     * Perhitungan murni satu pintu sesuai SPEC 04 (`getFinancialSummary`).
     */
    public static function calculate(
        int $estimatedCost,
        ?string $serviceType,
        int $approvedServiceCount,
        int $approvedServiceCost,
        int $paid,
    ): self {
        $hasApprovedService = $approvedServiceCount > 0;
        $costSource = $hasApprovedService ? self::COST_SOURCE_APPROVED : self::COST_SOURCE_ESTIMATE;
        $serviceCost = $hasApprovedService ? $approvedServiceCost : $estimatedCost;
        $remaining = max($serviceCost - $paid, 0);
        $overpaid = max($paid - $serviceCost, 0);
        $noCharge = $serviceCost <= 0;
        $isWarrantyClaim = $serviceType === Service::TYPE_WARRANTY_CLAIM;

        if ($serviceCost <= 0) {
            $paymentStatus = $isWarrantyClaim
                ? self::STATUS_TANPA_BIAYA
                : self::STATUS_BELUM_BAYAR;
        } elseif ($paid >= $serviceCost) {
            $paymentStatus = self::STATUS_LUNAS;
        } elseif ($paid > 0) {
            $paymentStatus = self::STATUS_SEBAGIAN;
        } else {
            $paymentStatus = self::STATUS_BELUM_BAYAR;
        }

        return new self(
            estimatedCost: $estimatedCost,
            approvedServiceCost: $approvedServiceCost,
            costSource: $costSource,
            serviceCost: $serviceCost,
            paid: $paid,
            remaining: $remaining,
            overpaid: $overpaid,
            noCharge: $noCharge,
            paymentStatus: $paymentStatus,
        );
    }

    /**
     * Hitung dari koleksi item dan pembayaran (murni tanpa query DB).
     *
     * @param  iterable<int, ServiceItem|array<string, mixed>>  $items
     * @param  iterable<int, Payment|array<string, mixed>>  $payments
     */
    public static function fromCollections(
        int $estimatedCost,
        ?string $serviceType,
        iterable $items,
        iterable $payments,
    ): self {
        $approvedCount = 0;
        $approvedCost = 0;

        foreach ($items as $item) {
            $itemType = $item instanceof ServiceItem ? $item->item_type : ($item['item_type'] ?? null);
            $approvalStatus = $item instanceof ServiceItem ? $item->approval_status : ($item['approval_status'] ?? null);
            $subtotal = $item instanceof ServiceItem ? (int) ($item->subtotal ?? 0) : (int) ($item['subtotal'] ?? 0);

            $isServiceItem = $itemType === ItemType::SERVICE || $itemType === ItemType::SERVICE->value;
            $isApproved = $approvalStatus === ApprovalStatus::APPROVED || $approvalStatus === ApprovalStatus::APPROVED->value;

            if ($isServiceItem && $isApproved) {
                $approvedCount++;
                $approvedCost += $subtotal;
            }
        }

        $paid = 0;
        foreach ($payments as $payment) {
            $paymentType = $payment instanceof Payment ? $payment->payment_type : ($payment['payment_type'] ?? null);
            $amount = $payment instanceof Payment ? (int) $payment->amount : (int) ($payment['amount'] ?? 0);

            $isRefund = $paymentType === PaymentType::REFUND || $paymentType === PaymentType::REFUND->value;
            $paid += $isRefund ? -$amount : $amount;
        }

        return self::calculate(
            estimatedCost: $estimatedCost,
            serviceType: $serviceType,
            approvedServiceCount: $approvedCount,
            approvedServiceCost: $approvedCost,
            paid: $paid,
        );
    }

    /**
     * Hitung untuk satu tiket. Memanfaatkan kolom agregat atau relasi yang sudah di-eager-load
     * agar tidak memicu query tambahan.
     */
    public static function forService(Service $service): self
    {
        if (
            array_key_exists('approved_service_count', $service->getAttributes())
            && array_key_exists('approved_service_cost', $service->getAttributes())
            && array_key_exists('paid_amount', $service->getAttributes())
        ) {
            return self::calculate(
                estimatedCost: (int) ($service->estimated_cost ?? 0),
                serviceType: $service->service_type,
                approvedServiceCount: (int) $service->getAttribute('approved_service_count'),
                approvedServiceCost: (int) $service->getAttribute('approved_service_cost'),
                paid: (int) $service->getAttribute('paid_amount'),
            );
        }

        if ($service->relationLoaded('items') && $service->relationLoaded('payments')) {
            return self::fromCollections(
                estimatedCost: (int) ($service->estimated_cost ?? 0),
                serviceType: $service->service_type,
                items: $service->items,
                payments: $service->payments,
            );
        }

        $summaries = self::forServices(collect([$service]));

        return $summaries[$service->id];
    }

    /**
     * Hitung untuk banyak tiket sekaligus dalam jumlah query konstan (tanpa N+1).
     *
     * @param  Collection<int, Service>  $services
     * @return array<int, self>
     */
    public static function forServices(Collection $services): array
    {
        if ($services->isEmpty()) {
            return [];
        }

        $result = [];
        $needAggregateIds = [];

        foreach ($services as $service) {
            if (
                array_key_exists('approved_service_count', $service->getAttributes())
                && array_key_exists('approved_service_cost', $service->getAttributes())
                && array_key_exists('paid_amount', $service->getAttributes())
            ) {
                $result[$service->id] = self::calculate(
                    estimatedCost: (int) ($service->estimated_cost ?? 0),
                    serviceType: $service->service_type,
                    approvedServiceCount: (int) $service->getAttribute('approved_service_count'),
                    approvedServiceCost: (int) $service->getAttribute('approved_service_cost'),
                    paid: (int) $service->getAttribute('paid_amount'),
                );
            } elseif ($service->relationLoaded('items') && $service->relationLoaded('payments')) {
                $result[$service->id] = self::fromCollections(
                    estimatedCost: (int) ($service->estimated_cost ?? 0),
                    serviceType: $service->service_type,
                    items: $service->items,
                    payments: $service->payments,
                );
            } else {
                $needAggregateIds[] = $service->id;
            }
        }

        if ($needAggregateIds === []) {
            return $result;
        }

        $itemAggregates = DB::table('service_items')
            ->selectRaw('service_id, COUNT(*) AS approved_count, COALESCE(SUM(subtotal), 0) AS approved_cost')
            ->whereIn('service_id', $needAggregateIds)
            ->where('item_type', ItemType::SERVICE->value)
            ->where('approval_status', ApprovalStatus::APPROVED->value)
            ->groupBy('service_id')
            ->get()
            ->keyBy('service_id');

        $paymentAggregates = DB::table('payments')
            ->selectRaw("service_id, COALESCE(SUM(CASE WHEN payment_type = 'REFUND' THEN -amount ELSE amount END), 0) AS paid_amount")
            ->whereIn('service_id', $needAggregateIds)
            ->groupBy('service_id')
            ->get()
            ->keyBy('service_id');

        foreach ($services as $service) {
            if (isset($result[$service->id])) {
                continue;
            }

            $itemRow = $itemAggregates->get($service->id);
            $paymentRow = $paymentAggregates->get($service->id);

            $result[$service->id] = self::calculate(
                estimatedCost: (int) ($service->estimated_cost ?? 0),
                serviceType: $service->service_type,
                approvedServiceCount: (int) ($itemRow->approved_count ?? 0),
                approvedServiceCost: (int) ($itemRow->approved_cost ?? 0),
                paid: (int) ($paymentRow->paid_amount ?? 0),
            );
        }

        return $result;
    }

    /**
     * @return array<string, int|string|bool>
     */
    public function toArray(): array
    {
        return [
            'estimatedCost' => $this->estimatedCost,
            'approvedServiceCost' => $this->approvedServiceCost,
            'costSource' => $this->costSource,
            'serviceCost' => $this->serviceCost,
            'paid' => $this->paid,
            'remaining' => $this->remaining,
            'overpaid' => $this->overpaid,
            'noCharge' => $this->noCharge,
            'paymentStatus' => $this->paymentStatus,
        ];
    }
}
