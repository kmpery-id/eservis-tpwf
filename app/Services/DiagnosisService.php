<?php

namespace App\Services;

use App\Enums\DiagnosisSubmission;
use App\Enums\ServiceStatus;
use App\Models\Diagnosis;
use App\Models\Service;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

class DiagnosisService
{
    public function __construct(
        private readonly ServiceStatusService $statusService,
    ) {}

    /**
     * Pastikan pelaku adalah teknisi yang ditugaskan pada tiket ini.
     *
     * @throws AuthorizationException
     * @throws NotFoundHttpException
     */
    public function ensureTechnicianAssigned(User $actor, ?Service $service): void
    {
        if (! $actor->isTechnician()) {
            throw new AuthorizationException('Akses tidak diizinkan.');
        }

        if ($service === null || $service->technician_id !== $actor->id) {
            throw new NotFoundHttpException('Service tidak ditemukan atau bukan tugas Anda.');
        }
    }

    /**
     * Mulai pemeriksaan oleh teknisi yang ditugaskan: MASUK -> DICEK.
     */
    public function startCheck(Service $service, User $actor): Service
    {
        $this->ensureTechnicianAssigned($actor, $service);

        if ($service->status !== ServiceStatus::MASUK) {
            throw ValidationException::withMessages([
                'diagnosis' => 'Pemeriksaan hanya dapat dimulai dari status MASUK.',
            ])->errorBag('diagnosis');
        }

        return $this->statusService->transition(
            service: $service,
            toStatus: ServiceStatus::DICEK,
            note: 'Teknisi mulai pemeriksaan.',
            actor: $actor,
        );
    }

    /**
     * Tambahkan draft diagnosis baru; jika status tiket masih MASUK, otomatis pindah ke DICEK.
     *
     * @param  array<string, mixed>  $data
     */
    public function create(Service $service, User $actor, array $data): Diagnosis
    {
        $this->ensureTechnicianAssigned($actor, $service);

        if (ServiceStatusService::isTerminal($service->status)) {
            throw ValidationException::withMessages([
                'diagnosis' => 'Tiket sudah tidak dapat ditambahkan diagnosis baru.',
            ])->errorBag('diagnosis');
        }

        $payload = $this->normalizePayload($data);

        return DB::transaction(function () use ($service, $actor, $payload): Diagnosis {
            $diagnosis = Diagnosis::query()->create([
                'service_id' => $service->id,
                'technician_id' => $actor->id,
                'diagnosis' => $payload['diagnosis'],
                'damage_found' => $payload['damage_found'],
                'recommended_action' => $payload['recommended_action'],
                'technician_note' => $payload['technician_note'],
                'submission_status' => DiagnosisSubmission::DRAFT,
            ]);

            if ($service->status === ServiceStatus::MASUK) {
                $this->statusService->transition(
                    service: $service,
                    toStatus: ServiceStatus::DICEK,
                    note: 'Teknisi menambahkan diagnosis dan mulai pemeriksaan.',
                    actor: $actor,
                );
            }

            return $diagnosis->refresh();
        });
    }

    /**
     * Ubah draft diagnosis milik teknisi yang ditugaskan.
     *
     * @param  array<string, mixed>  $data
     */
    public function update(Diagnosis $diagnosis, User $actor, array $data): Diagnosis
    {
        $diagnosis->loadMissing('service');
        $service = $diagnosis->service;

        $this->ensureTechnicianAssigned($actor, $service);

        if ($service !== null && ServiceStatusService::isTerminal($service->status)) {
            throw ValidationException::withMessages([
                'diagnosis' => 'Tiket selesai tidak dapat mengubah diagnosis.',
            ])->errorBag('diagnosis');
        }

        if ($diagnosis->technician_id !== $actor->id) {
            throw new AuthorizationException('Diagnosis bukan milik teknisi ini.');
        }

        if ($diagnosis->submission_status !== DiagnosisSubmission::DRAFT) {
            throw ValidationException::withMessages([
                'diagnosis' => 'Diagnosis yang sudah diajukan tidak dapat diedit langsung.',
            ])->errorBag('diagnosis');
        }

        $payload = $this->normalizePayload($data);

        return DB::transaction(function () use ($diagnosis, $payload): Diagnosis {
            $diagnosis->forceFill([
                'diagnosis' => $payload['diagnosis'],
                'damage_found' => $payload['damage_found'],
                'recommended_action' => $payload['recommended_action'],
                'technician_note' => $payload['technician_note'],
            ]);
            $diagnosis->save();

            return $diagnosis->refresh();
        });
    }

    /**
     * Ajukan draft diagnosis ke Admin Service: DRAFT -> SUBMITTED dan tiket -> MENUNGGU_REVIEW_ADMIN.
     */
    public function submit(Diagnosis $diagnosis, User $actor): Diagnosis
    {
        $diagnosis->loadMissing('service');
        $service = $diagnosis->service;

        $this->ensureTechnicianAssigned($actor, $service);

        if ($diagnosis->technician_id !== $actor->id) {
            throw new AuthorizationException('Diagnosis bukan milik teknisi ini.');
        }

        if ($diagnosis->submission_status !== DiagnosisSubmission::DRAFT) {
            throw ValidationException::withMessages([
                'diagnosis' => 'Hanya diagnosis DRAFT yang dapat diajukan.',
            ])->errorBag('diagnosis');
        }

        return DB::transaction(function () use ($diagnosis, $service, $actor): Diagnosis {
            $diagnosis->forceFill([
                'submission_status' => DiagnosisSubmission::SUBMITTED,
                'submitted_at' => now(),
            ]);
            $diagnosis->save();

            $this->statusService->transition(
                service: $service,
                toStatus: ServiceStatus::MENUNGGU_REVIEW_ADMIN,
                note: 'Diagnosis dikirim ke Admin Service.',
                actor: $actor,
            );

            return $diagnosis->refresh();
        });
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array{diagnosis: string, damage_found: ?string, recommended_action: ?string, technician_note: ?string}
     */
    private function normalizePayload(array $data): array
    {
        $diagnosisText = is_scalar($data['diagnosis'] ?? null)
            ? trim((string) $data['diagnosis'])
            : '';

        if (mb_strlen($diagnosisText) < 3) {
            throw ValidationException::withMessages([
                'diagnosis' => 'Hasil diagnosis wajib diisi minimal 3 karakter.',
            ])->errorBag('diagnosis');
        }

        return [
            'diagnosis' => $diagnosisText,
            'damage_found' => $this->normalizeOptional($data['damage_found'] ?? null),
            'recommended_action' => $this->normalizeOptional($data['recommended_action'] ?? null),
            'technician_note' => $this->normalizeOptional($data['technician_note'] ?? null),
        ];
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
