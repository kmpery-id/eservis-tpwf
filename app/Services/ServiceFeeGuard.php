<?php

namespace App\Services;

use App\Models\Service;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

class ServiceFeeGuard
{
    public const string ERROR_TERMINAL = 'Biaya jasa tidak dapat ditambah atau diubah setelah tiket selesai/ditutup.';

    public const string ERROR_PAID_OFF = 'Biaya jasa tidak dapat ditambah atau diubah setelah transaksi lunas.';

    /**
     * Pastikan biaya jasa pada tiket masih dapat ditambah, diubah, atau dihapus (SPEC 04).
     *
     * @throws NotFoundHttpException
     * @throws ValidationException
     */
    public function assertMutable(Service $service, string $errorBag = 'estimate'): void
    {
        $fresh = Service::query()->find($service->id);
        if ($fresh === null) {
            throw new NotFoundHttpException('Service tidak ditemukan.');
        }

        if (ServiceStatusService::isTerminal($fresh->status)) {
            throw ValidationException::withMessages([
                'estimate' => self::ERROR_TERMINAL,
            ])->errorBag($errorBag);
        }

        // Kunci hanya bila biaya jasa yang SUDAH DISETUJUI telah lunas.
        // DP / bayar sebagian, biaya 0, maupun estimasi lama (ESTIMATE) tidak mengunci biaya jasa.
        $summary = FinancialSummary::forService($fresh);
        if (
            $summary->costSource === FinancialSummary::COST_SOURCE_APPROVED
            && $summary->paymentStatus === FinancialSummary::STATUS_LUNAS
        ) {
            throw ValidationException::withMessages([
                'estimate' => self::ERROR_PAID_OFF,
            ])->errorBag($errorBag);
        }
    }

    /**
     * Cek boolean apakah biaya jasa pada tiket dapat diubah (untuk kontrol tampilan).
     */
    public function isMutable(Service $service, ?FinancialSummary $summary = null): bool
    {
        if (ServiceStatusService::isTerminal($service->status)) {
            return false;
        }

        $resolvedSummary = $summary ?? FinancialSummary::forService($service);

        if (
            $resolvedSummary->costSource === FinancialSummary::COST_SOURCE_APPROVED
            && $resolvedSummary->paymentStatus === FinancialSummary::STATUS_LUNAS
        ) {
            return false;
        }

        return true;
    }
}
