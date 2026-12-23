<?php

namespace App\Services;

use App\Enums\ApprovalStatus;
use App\Enums\ItemType;
use App\Enums\PaymentMethod;
use App\Enums\PaymentType;
use App\Models\Diagnosis;
use App\Models\Payment;
use App\Models\Service;
use App\Models\ServiceItem;
use App\Support\ActorLabel;
use App\Support\QrCodeSvg;
use Illuminate\Support\Collection;
use Throwable;

final class InvoiceService
{
    /**
     * Susun data Ringkasan Pembayaran Servis (setara `getInvoiceData` pada aplikasi asli).
     *
     * @return array{
     *     business: array<string, mixed>,
     *     service: Service,
     *     diagnoses: Collection<int, Diagnosis>,
     *     serviceFees: list<array{
     *         id: int,
     *         item_name: string,
     *         qty: int,
     *         unit_price: int,
     *         subtotal: int,
     *         description: ?string,
     *     }>,
     *     components: list<array{
     *         id: int,
     *         item_name: string,
     *         qty: int,
     *         description: ?string,
     *     }>,
     *     payments: list<array{
     *         id: int,
     *         paid_at: mixed,
     *         payment_type: PaymentType,
     *         payment_type_label: string,
     *         payment_method: PaymentMethod,
     *         payment_method_label: string,
     *         amount: int,
     *         signed_amount: int,
     *         is_refund: bool,
     *         receiver_name: string,
     *         note: ?string,
     *     }>,
     *     financialSummary: FinancialSummary,
     * }
     */
    public function invoiceData(Service $service): array
    {
        $this->loadDocumentRelations($service, includeDiagnoses: true);

        $serviceFees = $service->items
            ->filter(static fn (ServiceItem $item): bool => $item->item_type === ItemType::SERVICE
                && $item->approval_status === ApprovalStatus::APPROVED)
            ->map(static fn (ServiceItem $item): array => [
                'id' => (int) $item->id,
                'item_name' => (string) $item->item_name,
                'qty' => (int) $item->qty,
                'unit_price' => (int) ($item->unit_price ?? 0),
                'subtotal' => (int) ($item->subtotal ?? 0),
                'description' => $item->description,
            ])
            ->values()
            ->all();

        $components = $service->items
            ->filter(static fn (ServiceItem $item): bool => $item->item_type === ItemType::COMPONENT
                && $item->approval_status === ApprovalStatus::APPROVED)
            ->map(static fn (ServiceItem $item): array => [
                'id' => (int) $item->id,
                'item_name' => (string) $item->item_name,
                'qty' => (int) $item->qty,
                'description' => $item->description,
            ])
            ->values()
            ->all();

        return [
            'business' => $this->businessProfile(),
            'service' => $service,
            'diagnoses' => $service->diagnoses->values(),
            'serviceFees' => $serviceFees,
            'components' => $components,
            'payments' => $this->mapPayments($service),
            'financialSummary' => FinancialSummary::forService($service),
        ];
    }

    /**
     * Susun data Tanda Terima Barang Servis (setara `GET /api/services/:id/receipt`).
     *
     * @return array{
     *     business: array<string, mixed>,
     *     service: Service,
     *     payments: list<array{
     *         id: int,
     *         paid_at: mixed,
     *         payment_type: PaymentType,
     *         payment_type_label: string,
     *         payment_method: PaymentMethod,
     *         payment_method_label: string,
     *         amount: int,
     *         signed_amount: int,
     *         is_refund: bool,
     *         receiver_name: string,
     *         note: ?string,
     *     }>,
     *     dpTotal: int,
     *     financialSummary: FinancialSummary,
     *     trackingUrl: string,
     *     trackingQrSvg: ?string,
     * }
     */
    public function receiptData(Service $service): array
    {
        $this->loadDocumentRelations($service, includeDiagnoses: false);

        $dpTotal = (int) $service->payments
            ->filter(static fn (Payment $payment): bool => $payment->payment_type === PaymentType::DP)
            ->sum(static fn (Payment $payment): int => (int) $payment->amount);

        $trackingUrl = route('tracking.show', [
            'serviceCode' => $service->service_code,
            'token' => $service->public_token,
        ]);

        $trackingQrSvg = null;
        try {
            $trackingQrSvg = QrCodeSvg::render($trackingUrl, 180);
        } catch (Throwable) {
            $trackingQrSvg = null;
        }

        return [
            'business' => $this->businessProfile(),
            'service' => $service,
            'payments' => $this->mapPayments($service),
            'dpTotal' => $dpTotal,
            'financialSummary' => FinancialSummary::forService($service),
            'trackingUrl' => $trackingUrl,
            'trackingQrSvg' => $trackingQrSvg,
        ];
    }

    public static function deviceLabel(Service $service): string
    {
        $device = $service->device;
        if ($device === null) {
            return '-';
        }

        $brandModel = trim(implode(' ', array_filter([
            $device->brand,
            $device->model,
        ], static fn (?string $part): bool => $part !== null && trim($part) !== '')));

        return implode(' · ', array_filter([
            $device->device_type,
            $brandModel,
        ], static fn (?string $part): bool => $part !== null && trim($part) !== '')) ?: '-';
    }

    /**
     * @param  array<string, mixed>  $business
     */
    public static function contactLine(array $business): string
    {
        return implode(' · ', array_filter([
            isset($business['phone']) ? trim((string) $business['phone']) : '',
            isset($business['email']) ? trim((string) $business['email']) : '',
            isset($business['website']) ? trim((string) $business['website']) : '',
        ], static fn (string $part): bool => $part !== '' && $part !== '-'));
    }

    public static function paymentTypeLabel(PaymentType $type): string
    {
        return $type === PaymentType::REFUND
            ? 'Refund/Koreksi'
            : $type->label();
    }

    public static function paymentMethodLabel(PaymentMethod $method): string
    {
        return $method->label();
    }

    private function loadDocumentRelations(Service $service, bool $includeDiagnoses): void
    {
        $relations = [
            'customer',
            'device',
            'technician',
            'creator',
            'items' => static fn ($query) => $query
                ->orderBy('created_at')
                ->orderBy('id'),
            'payments' => static fn ($query) => $query
                ->with('receiver')
                ->orderBy('paid_at')
                ->orderBy('id'),
        ];

        if ($includeDiagnoses) {
            $relations['diagnoses'] = static fn ($query) => $query
                ->orderBy('created_at')
                ->orderBy('id');
        }

        $service->load($relations);
    }

    /**
     * @return list<array{
     *     id: int,
     *     paid_at: mixed,
     *     payment_type: PaymentType,
     *     payment_type_label: string,
     *     payment_method: PaymentMethod,
     *     payment_method_label: string,
     *     amount: int,
     *     signed_amount: int,
     *     is_refund: bool,
     *     receiver_name: string,
     *     note: ?string,
     * }>
     */
    private function mapPayments(Service $service): array
    {
        return $service->payments
            ->map(static function (Payment $payment) use ($service): array {
                $isRefund = $payment->payment_type === PaymentType::REFUND;
                $amount = (int) $payment->amount;
                $receiverName = ActorLabel::name($payment->receiver, $service->creator);

                return [
                    'id' => (int) $payment->id,
                    'paid_at' => $payment->paid_at,
                    'payment_type' => $payment->payment_type,
                    'payment_type_label' => self::paymentTypeLabel($payment->payment_type),
                    'payment_method' => $payment->payment_method,
                    'payment_method_label' => self::paymentMethodLabel($payment->payment_method),
                    'amount' => $amount,
                    'signed_amount' => $isRefund ? -$amount : $amount,
                    'is_refund' => $isRefund,
                    'receiver_name' => $receiverName !== '' ? $receiverName : '-',
                    'note' => $payment->note,
                ];
            })
            ->values()
            ->all();
    }

    /**
     * @return array<string, mixed>
     */
    private function businessProfile(): array
    {
        $profile = config('business', []);

        return is_array($profile) ? $profile : [];
    }
}
