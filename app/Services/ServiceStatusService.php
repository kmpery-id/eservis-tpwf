<?php

namespace App\Services;

use App\Enums\ServiceStatus;
use App\Models\Service;
use App\Models\ServiceStatusHistory;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class ServiceStatusService
{
    /**
     * Status terminal backend (tidak dapat dialihkan / tidak dapat tambah diagnosis / biaya terkunci).
     */
    public static function isTerminal(ServiceStatus $status): bool
    {
        return in_array($status, [
            ServiceStatus::SELESAI,
            ServiceStatus::MENUNGGU_DIAMBIL,
            ServiceStatus::DIAMBIL,
            ServiceStatus::DITOLAK_PELANGGAN,
            ServiceStatus::DIBATALKAN,
            ServiceStatus::CLAIM_GARANSI,
        ], true);
    }

    /**
     * Nada warna panah riwayat status mengikuti `statusTone` pada aplikasi asli.
     */
    public static function tone(ServiceStatus $status): string
    {
        return match ($status) {
            ServiceStatus::DITOLAK_PELANGGAN, ServiceStatus::DIBATALKAN => 'danger',
            ServiceStatus::SELESAI, ServiceStatus::MENUNGGU_DIAMBIL, ServiceStatus::DIAMBIL => 'success',
            ServiceStatus::MENUNGGU_PERSETUJUAN, ServiceStatus::MENUNGGU_SPAREPART => 'warning',
            ServiceStatus::CLAIM_GARANSI => 'warranty',
            ServiceStatus::DICEK, ServiceStatus::MENUNGGU_REVIEW_ADMIN, ServiceStatus::PROSES => 'info',
            ServiceStatus::MASUK => 'neutral',
        };
    }

    /**
     * @return list<string>
     */
    public static function validValues(): array
    {
        return array_map(
            static fn (ServiceStatus $status): string => $status->value,
            ServiceStatus::cases(),
        );
    }

    /**
     * Satu pintu pencatatan baris `service_status_history` (termasuk aksi yang tidak mengubah status,
     * misalnya pengalihan teknisi atau penghapusan item).
     */
    public function recordHistory(
        Service $service,
        ServiceStatus $status,
        ?string $note,
        User $actor,
        ?int $durationMinutes = null,
    ): ServiceStatusHistory {
        return ServiceStatusHistory::query()->create([
            'service_id' => $service->id,
            'status' => $status,
            'note' => $note !== null && trim($note) !== '' ? trim($note) : null,
            'duration_minutes' => $durationMinutes,
            'changed_by' => $actor->id,
        ]);
    }

    /**
     * Satu pintu perubahan status tiket yang sekaligus memperbarui `completed_at` (saat SELESAI),
     * `updated_at`, atribut tambahan bila ada, serta menulis `service_status_history` dalam transaksi.
     *
     * @param  array<string, mixed>  $attributes
     */
    public function transition(
        Service $service,
        ServiceStatus $toStatus,
        ?string $note,
        User $actor,
        ?int $durationMinutes = null,
        array $attributes = [],
    ): Service {
        return DB::transaction(function () use ($service, $toStatus, $note, $actor, $durationMinutes, $attributes): Service {
            $payload = array_merge($attributes, [
                'status' => $toStatus,
            ]);

            if ($toStatus === ServiceStatus::SELESAI && $service->completed_at === null) {
                $payload['completed_at'] = now();
            }

            $service->forceFill($payload);
            $service->updated_at = now();
            $service->save();

            $this->recordHistory($service, $toStatus, $note, $actor, $durationMinutes);

            return $service;
        });
    }
}
