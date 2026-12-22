<?php

namespace App\Services;

use App\Enums\ApprovalStatus;
use App\Enums\ItemType;
use App\Enums\PaymentMethod;
use App\Enums\PaymentType;
use App\Enums\ServiceStatus;
use App\Models\Payment;
use App\Models\Service;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

class PaymentService
{
    public const string ERROR_PICKED_UP = 'Service yang sudah diambil tidak dapat ditambah pembayaran baru.';

    public const string ERROR_REFUND_EXCEEDS_PAID = 'Refund tidak boleh melebihi total pembayaran bersih.';

    public const string ERROR_NO_SERVICE_COST = 'Belum ada tagihan biaya jasa yang perlu dibayar.';

    public const string ERROR_EXCEEDS_REMAINING = 'Nominal pembayaran melebihi sisa tagihan jasa.';

    /**
     * Catat pembayaran (DP / Pembayaran / Pelunasan / Refund-Koreksi) secara atomik
     * dengan lockForUpdate pada baris tiket sehingga dua pembayaran bersamaan tidak dapat
     * melebihi sisa tagihan atau total pembayaran bersih (SPEC 04).
     *
     * @param  array<string, mixed>  $data
     * @return array{payment: Payment, financialSummary: FinancialSummary}
     *
     * @throws AuthorizationException
     * @throws NotFoundHttpException
     * @throws ValidationException
     */
    public function record(Service $service, User $actor, array $data): array
    {
        $response = Gate::forUser($actor)->inspect('operate', $service);
        if ($response->denied()) {
            throw new AuthorizationException($response->message() ?: 'Akses tidak diizinkan.');
        }

        $amount = $this->parseAmount($data['amount'] ?? null);
        $paymentType = $this->parsePaymentType($data);
        $paymentMethod = $this->parsePaymentMethod($data['payment_method'] ?? null);
        $note = $this->normalizeOptional($data['note'] ?? null);

        return DB::transaction(function () use ($service, $actor, $amount, $paymentType, $paymentMethod, $note): array {
            $freshService = Service::query()->lockForUpdate()->find($service->id);
            if ($freshService === null) {
                throw new NotFoundHttpException('Service tidak ditemukan.');
            }

            if ($freshService->status === ServiceStatus::DIAMBIL) {
                throw ValidationException::withMessages([
                    'payment' => self::ERROR_PICKED_UP,
                ])->errorBag('payment');
            }

            $summary = $this->lockedFinancialSummary($freshService);

            if ($paymentType === PaymentType::REFUND) {
                if ($amount > $summary->paid) {
                    throw ValidationException::withMessages([
                        'amount' => self::ERROR_REFUND_EXCEEDS_PAID,
                    ])->errorBag('payment');
                }
            } else {
                if ($summary->serviceCost <= 0) {
                    throw ValidationException::withMessages([
                        'payment' => self::ERROR_NO_SERVICE_COST,
                    ])->errorBag('payment');
                }

                if ($amount > $summary->remaining) {
                    throw ValidationException::withMessages([
                        'amount' => self::ERROR_EXCEEDS_REMAINING,
                    ])->errorBag('payment');
                }
            }

            $payment = Payment::query()->create([
                'service_id' => $freshService->id,
                'amount' => $amount,
                'payment_type' => $paymentType,
                'payment_method' => $paymentMethod,
                'note' => $note,
                'received_by' => $actor->id,
                'paid_at' => now(),
            ]);

            $updatedSummary = $this->lockedFinancialSummary($freshService);

            return [
                'payment' => $payment->refresh()->load('receiver'),
                'financialSummary' => $updatedSummary,
            ];
        });
    }

    /**
     * Hitung ulang ringkasan keuangan langsung dari database dengan locking read
     * di dalam transaksi agar selalu membaca keadaan terbaru (bukan snapshot basi).
     */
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

    private function parseAmount(mixed $value): int
    {
        if (is_bool($value)) {
            throw ValidationException::withMessages([
                'amount' => 'Nominal pembayaran harus berupa bilangan bulat minimal Rp 1.',
            ])->errorBag('payment');
        }

        if (is_int($value)) {
            if ($value < 1) {
                throw ValidationException::withMessages([
                    'amount' => 'Nominal pembayaran harus minimal Rp 1.',
                ])->errorBag('payment');
            }

            return $value;
        }

        if (is_string($value)) {
            $trimmed = trim($value);
            if (preg_match('/^-?\d+$/', $trimmed) === 1) {
                $parsed = (int) $trimmed;
                if ($parsed < 1) {
                    throw ValidationException::withMessages([
                        'amount' => 'Nominal pembayaran harus minimal Rp 1.',
                    ])->errorBag('payment');
                }

                return $parsed;
            }
        }

        throw ValidationException::withMessages([
            'amount' => 'Nominal pembayaran harus berupa bilangan bulat minimal Rp 1.',
        ])->errorBag('payment');
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function parsePaymentType(array $data): PaymentType
    {
        if (! array_key_exists('payment_type', $data) || $data['payment_type'] === null) {
            return PaymentType::PAYMENT;
        }

        $value = $data['payment_type'];
        $resolved = $value instanceof PaymentType
            ? $value
            : (is_scalar($value) ? PaymentType::tryFrom(trim((string) $value)) : null);

        if ($resolved === null) {
            throw ValidationException::withMessages([
                'payment_type' => 'Jenis pembayaran tidak valid.',
            ])->errorBag('payment');
        }

        return $resolved;
    }

    private function parsePaymentMethod(mixed $value): PaymentMethod
    {
        $resolved = $value instanceof PaymentMethod
            ? $value
            : (is_scalar($value) ? PaymentMethod::tryFrom(trim((string) $value)) : null);

        if ($resolved === null) {
            throw ValidationException::withMessages([
                'payment_method' => 'Metode pembayaran tidak valid.',
            ])->errorBag('payment');
        }

        return $resolved;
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
