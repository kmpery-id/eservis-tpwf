<?php

namespace Tests\Unit;

use App\Enums\ApprovalStatus;
use App\Enums\ItemType;
use App\Enums\PaymentType;
use App\Models\Service;
use App\Services\FinancialSummary;
use PHPUnit\Framework\TestCase;

class FinancialSummaryTest extends TestCase
{
    public function test_zero_cost_non_warranty_is_belum_bayar_never_lunas(): void
    {
        $summary = FinancialSummary::calculate(
            estimatedCost: 0,
            serviceType: 'Perbaikan',
            approvedServiceCount: 0,
            approvedServiceCost: 0,
            paid: 0,
        );

        $this->assertSame(0, $summary->estimatedCost);
        $this->assertSame(0, $summary->approvedServiceCost);
        $this->assertSame(FinancialSummary::COST_SOURCE_ESTIMATE, $summary->costSource);
        $this->assertSame(0, $summary->serviceCost);
        $this->assertSame(0, $summary->paid);
        $this->assertSame(0, $summary->remaining);
        $this->assertSame(0, $summary->overpaid);
        $this->assertTrue($summary->noCharge);
        $this->assertSame(FinancialSummary::STATUS_BELUM_BAYAR, $summary->paymentStatus);
    }

    public function test_zero_cost_with_dp_still_belum_bayar_and_tracks_overpaid(): void
    {
        $summary = FinancialSummary::calculate(
            estimatedCost: 0,
            serviceType: 'Perbaikan',
            approvedServiceCount: 0,
            approvedServiceCost: 0,
            paid: 50000,
        );

        $this->assertTrue($summary->noCharge);
        $this->assertSame(0, $summary->remaining);
        $this->assertSame(50000, $summary->overpaid);
        $this->assertSame(FinancialSummary::STATUS_BELUM_BAYAR, $summary->paymentStatus);
    }

    public function test_warranty_claim_without_charge_is_tanpa_biaya(): void
    {
        $summary = FinancialSummary::calculate(
            estimatedCost: 0,
            serviceType: Service::TYPE_WARRANTY_CLAIM,
            approvedServiceCount: 0,
            approvedServiceCost: 0,
            paid: 0,
        );

        $this->assertTrue($summary->noCharge);
        $this->assertSame(FinancialSummary::STATUS_TANPA_BIAYA, $summary->paymentStatus);

        // Bila sebelumnya ada DP sebelum dialihkan ke Claim Garansi, tetap TANPA_BIAYA + overpaid tercatat.
        $withPriorDp = FinancialSummary::calculate(
            estimatedCost: 0,
            serviceType: Service::TYPE_WARRANTY_CLAIM,
            approvedServiceCount: 0,
            approvedServiceCost: 0,
            paid: 100000,
        );

        $this->assertSame(100000, $withPriorDp->overpaid);
        $this->assertSame(FinancialSummary::STATUS_TANPA_BIAYA, $withPriorDp->paymentStatus);
    }

    public function test_partial_payment_returns_sebagian(): void
    {
        $summary = FinancialSummary::calculate(
            estimatedCost: 0,
            serviceType: 'Perbaikan',
            approvedServiceCount: 1,
            approvedServiceCost: 300000,
            paid: 100000,
        );

        $this->assertSame(FinancialSummary::COST_SOURCE_APPROVED, $summary->costSource);
        $this->assertSame(300000, $summary->serviceCost);
        $this->assertSame(100000, $summary->paid);
        $this->assertSame(200000, $summary->remaining);
        $this->assertSame(0, $summary->overpaid);
        $this->assertFalse($summary->noCharge);
        $this->assertSame(FinancialSummary::STATUS_SEBAGIAN, $summary->paymentStatus);
    }

    public function test_exact_payment_returns_lunas(): void
    {
        $summary = FinancialSummary::calculate(
            estimatedCost: 0,
            serviceType: 'Perbaikan',
            approvedServiceCount: 2,
            approvedServiceCost: 250000,
            paid: 250000,
        );

        $this->assertSame(0, $summary->remaining);
        $this->assertSame(0, $summary->overpaid);
        $this->assertSame(FinancialSummary::STATUS_LUNAS, $summary->paymentStatus);
    }

    public function test_overpaid_returns_lunas_and_positive_overpaid(): void
    {
        $summary = FinancialSummary::calculate(
            estimatedCost: 0,
            serviceType: 'Perbaikan',
            approvedServiceCount: 1,
            approvedServiceCost: 150000,
            paid: 200000,
        );

        $this->assertSame(0, $summary->remaining);
        $this->assertSame(50000, $summary->overpaid);
        $this->assertSame(FinancialSummary::STATUS_LUNAS, $summary->paymentStatus);
    }

    public function test_legacy_estimate_is_used_when_no_approved_service_items_and_overridden_once_approved(): void
    {
        $legacy = FinancialSummary::fromCollections(
            estimatedCost: 200000,
            serviceType: 'Perbaikan',
            items: [
                ['item_type' => ItemType::COMPONENT, 'approval_status' => ApprovalStatus::APPROVED, 'subtotal' => null],
                ['item_type' => ItemType::SERVICE, 'approval_status' => ApprovalStatus::PENDING, 'subtotal' => 400000],
                ['item_type' => ItemType::SERVICE, 'approval_status' => ApprovalStatus::REJECTED, 'subtotal' => 500000],
            ],
            payments: [
                ['payment_type' => PaymentType::DP, 'amount' => 50000],
            ],
        );

        $this->assertSame(FinancialSummary::COST_SOURCE_ESTIMATE, $legacy->costSource);
        $this->assertSame(200000, $legacy->serviceCost);
        $this->assertSame(0, $legacy->approvedServiceCost);
        $this->assertSame(150000, $legacy->remaining);
        $this->assertSame(FinancialSummary::STATUS_SEBAGIAN, $legacy->paymentStatus);

        $approved = FinancialSummary::fromCollections(
            estimatedCost: 200000,
            serviceType: 'Perbaikan',
            items: [
                ['item_type' => ItemType::COMPONENT, 'approval_status' => ApprovalStatus::APPROVED, 'subtotal' => null],
                ['item_type' => ItemType::SERVICE, 'approval_status' => ApprovalStatus::APPROVED, 'subtotal' => 350000],
                ['item_type' => ItemType::SERVICE, 'approval_status' => ApprovalStatus::PENDING, 'subtotal' => 999999],
            ],
            payments: [
                ['payment_type' => PaymentType::DP, 'amount' => 100000],
                ['payment_type' => PaymentType::FINAL_PAYMENT, 'amount' => 250000],
            ],
        );

        $this->assertSame(FinancialSummary::COST_SOURCE_APPROVED, $approved->costSource);
        $this->assertSame(350000, $approved->serviceCost);
        $this->assertSame(350000, $approved->approvedServiceCost);
        $this->assertSame(0, $approved->remaining);
        $this->assertSame(FinancialSummary::STATUS_LUNAS, $approved->paymentStatus);
    }

    public function test_refund_is_subtracted_from_paid_total(): void
    {
        $afterPartialRefund = FinancialSummary::fromCollections(
            estimatedCost: 0,
            serviceType: 'Perbaikan',
            items: [
                ['item_type' => ItemType::SERVICE, 'approval_status' => ApprovalStatus::APPROVED, 'subtotal' => 200000],
            ],
            payments: [
                ['payment_type' => PaymentType::DP, 'amount' => 100000],
                ['payment_type' => PaymentType::FINAL_PAYMENT, 'amount' => 100000],
                ['payment_type' => PaymentType::REFUND, 'amount' => 50000],
            ],
        );

        $this->assertSame(150000, $afterPartialRefund->paid);
        $this->assertSame(50000, $afterPartialRefund->remaining);
        $this->assertSame(0, $afterPartialRefund->overpaid);
        $this->assertSame(FinancialSummary::STATUS_SEBAGIAN, $afterPartialRefund->paymentStatus);

        $afterFullRefund = FinancialSummary::fromCollections(
            estimatedCost: 0,
            serviceType: 'Perbaikan',
            items: [
                ['item_type' => ItemType::SERVICE, 'approval_status' => ApprovalStatus::APPROVED, 'subtotal' => 200000],
            ],
            payments: [
                ['payment_type' => PaymentType::PAYMENT, 'amount' => 200000],
                ['payment_type' => PaymentType::REFUND, 'amount' => 200000],
            ],
        );

        $this->assertSame(0, $afterFullRefund->paid);
        $this->assertSame(200000, $afterFullRefund->remaining);
        $this->assertSame(FinancialSummary::STATUS_BELUM_BAYAR, $afterFullRefund->paymentStatus);
    }
}
