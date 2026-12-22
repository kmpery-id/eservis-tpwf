<?php

namespace App\Services;

use App\Enums\ServiceStatus;
use App\Models\Service;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class TicketAssignmentService
{
    public const string TRANSFER_TECHNICIAN = 'TECHNICIAN';

    public const string TRANSFER_WARRANTY_CLAIM = 'WARRANTY_CLAIM';

    public function __construct(
        private readonly ServiceStatusService $statusService,
    ) {}

    /**
     * Alihkan tiket ke teknisi lain (atau kembalikan ke operator) atau ke Claim Garansi produk.
     *
     * @param  array<string, mixed>  $data
     */
    public function assign(Service $service, User $actor, array $data): Service
    {
        $transferType = is_string($data['transfer_type'] ?? null) && $data['transfer_type'] !== ''
            ? trim($data['transfer_type'])
            : self::TRANSFER_TECHNICIAN;

        if (! in_array($transferType, [self::TRANSFER_TECHNICIAN, self::TRANSFER_WARRANTY_CLAIM], true)) {
            throw ValidationException::withMessages([
                'transfer_type' => 'Jenis pengalihan tiket tidak valid.',
            ])->errorBag('transfer');
        }

        $reason = is_scalar($data['reason'] ?? null) ? trim((string) $data['reason']) : '';
        if (mb_strlen($reason) < 3) {
            throw ValidationException::withMessages([
                'reason' => 'Alasan pengalihan minimal 3 karakter.',
            ])->errorBag('transfer');
        }

        if ($service->status === ServiceStatus::CLAIM_GARANSI) {
            throw ValidationException::withMessages([
                'transfer' => 'Tiket claim garansi dikerjakan service center dan tidak dapat dialihkan ke teknisi.',
            ])->errorBag('transfer');
        }

        if (ServiceStatusService::isTerminal($service->status)) {
            throw ValidationException::withMessages([
                'transfer' => 'Tiket yang sudah selesai atau ditutup tidak dapat dialihkan.',
            ])->errorBag('transfer');
        }

        if ($transferType === self::TRANSFER_WARRANTY_CLAIM) {
            return $this->statusService->transition(
                service: $service,
                toStatus: ServiceStatus::CLAIM_GARANSI,
                note: "Tiket dialihkan ke claim garansi produk. Alasan: {$reason}.",
                actor: $actor,
                attributes: [
                    'technician_id' => null,
                    'service_type' => Service::TYPE_WARRANTY_CLAIM,
                    'estimated_cost' => 0,
                ],
            );
        }

        $rawTechnicianId = $data['technician_id'] ?? null;
        $technicianId = ($rawTechnicianId !== null && $rawTechnicianId !== '')
            ? (int) $rawTechnicianId
            : null;

        $technician = null;
        if ($technicianId !== null) {
            /** @var User|null $technician */
            $technician = User::query()
                ->activeTechnicians()
                ->whereKey($technicianId)
                ->first();

            if ($technician === null) {
                throw ValidationException::withMessages([
                    'technician_id' => 'Teknisi tidak ditemukan.',
                ])->errorBag('transfer');
            }
        }

        $service->loadMissing('technician');
        $previousTechnician = $service->technician?->name ?? 'belum ditugaskan';

        if ($technician !== null) {
            $note = $service->technician_id !== null
                ? "Tugas teknisi dialihkan dari {$previousTechnician} ke {$technician->name}. Alasan: {$reason}."
                : "Tugas teknisi diberikan kepada {$technician->name}. Alasan: {$reason}.";
        } else {
            $note = "Tugas teknisi dikembalikan ke operator. Sebelumnya: {$previousTechnician}. Alasan: {$reason}.";
        }

        return DB::transaction(function () use ($service, $technicianId, $note, $actor): Service {
            $service->forceFill([
                'technician_id' => $technicianId,
            ]);
            $service->updated_at = now();
            $service->save();

            $this->statusService->recordHistory(
                service: $service,
                status: $service->status,
                note: $note,
                actor: $actor,
            );

            return $service->refresh();
        });
    }
}
