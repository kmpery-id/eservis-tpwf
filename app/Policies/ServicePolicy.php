<?php

namespace App\Policies;

use App\Enums\ServiceStatus;
use App\Models\Service;
use App\Models\User;
use App\Services\ServiceStatusService;
use Illuminate\Auth\Access\Response;

class ServicePolicy
{
    public function view(User $user, Service $service): bool
    {
        return true;
    }

    public function operate(User $user, Service $service): Response
    {
        if (! $user->isOffice()) {
            return Response::deny('Akses tidak diizinkan.');
        }

        if ($user->isKepalaToko()) {
            return Response::allow();
        }

        if ($service->created_by === $user->id) {
            return Response::allow();
        }

        $service->loadMissing('creator');
        $ownerName = $service->creator?->name ?: 'admin penerima';

        return Response::deny(
            "Tiket ini ditangani {$ownerName}. Hanya {$ownerName} atau Kepala Toko yang dapat melanjutkan.",
        );
    }

    public function transfer(User $user, Service $service): Response
    {
        $operateResponse = $this->operate($user, $service);
        if ($operateResponse->denied()) {
            return $operateResponse;
        }

        if ($service->status === ServiceStatus::CLAIM_GARANSI) {
            return Response::deny(
                'Tiket claim garansi dikerjakan service center dan tidak dapat dialihkan ke teknisi.',
            );
        }

        if (ServiceStatusService::isTerminal($service->status)) {
            return Response::deny(
                'Tiket yang sudah selesai atau ditutup tidak dapat dialihkan.',
            );
        }

        return Response::allow();
    }
}
