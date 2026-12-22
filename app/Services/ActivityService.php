<?php

namespace App\Services;

use App\Enums\ActivityType;
use App\Enums\ServiceStatus;
use App\Models\Service;
use App\Models\ServiceActivity;
use App\Models\ServiceActivityPhoto;
use App\Models\User;
use App\Support\Format;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Throwable;

class ActivityService
{
    public const string ERROR_NOT_ASSIGNED = 'Service tidak ditemukan atau bukan tugas Anda.';

    public const string ERROR_WRONG_STATUS = 'Aktivitas pengerjaan hanya dapat ditambahkan saat service sedang diproses.';

    public const string ERROR_MIN_PHOTO = 'Minimal satu foto wajib diunggah.';

    public const string ERROR_MAX_PHOTO = 'Maksimal lima foto per aktivitas.';

    /**
     * @var array<string, int>
     */
    public const array DURATION_UNIT_MULTIPLIERS = [
        'MINUTE' => 1,
        'HOUR' => 60,
        'DAY' => 1440,
    ];

    public function __construct(
        private readonly PhotoStorage $photoStorage,
        private readonly ServiceStatusService $statusService,
    ) {}

    public static function formatDurationMinutes(int $totalMinutes): string
    {
        return Format::durationText($totalMinutes);
    }

    /**
     * Tambahkan aktivitas pengerjaan (Teknisi ditugaskan) atau aktivitas claim garansi
     * (Admin pemilik / Kepala Toko) secara atomik dengan lockForUpdate pada baris tiket.
     *
     * @param  array<string, mixed>  $data
     * @param  array<int, UploadedFile>  $photos
     *
     * @throws AuthorizationException
     * @throws NotFoundHttpException
     * @throws ValidationException
     */
    public function add(Service $service, User $actor, array $data, array $photos): ServiceActivity
    {
        /** @var array<int, string> $storedNames */
        $storedNames = [];

        try {
            return DB::transaction(function () use ($service, $actor, $data, $photos, &$storedNames): ServiceActivity {
                $freshService = Service::query()->lockForUpdate()->find($service->id);
                if ($freshService === null) {
                    throw new NotFoundHttpException('Service tidak ditemukan.');
                }

                $isClaimActivity = $freshService->status === ServiceStatus::CLAIM_GARANSI;

                if ($isClaimActivity) {
                    $response = Gate::forUser($actor)->inspect('operate', $freshService);
                    if ($response->denied()) {
                        throw new AuthorizationException($response->message() ?: 'Akses tidak diizinkan.');
                    }
                } else {
                    if (! $actor->isTechnician()) {
                        throw new AuthorizationException('Akses tidak diizinkan.');
                    }

                    if ($freshService->technician_id !== $actor->id) {
                        throw new NotFoundHttpException(self::ERROR_NOT_ASSIGNED);
                    }

                    if (! in_array($freshService->status, [ServiceStatus::PROSES, ServiceStatus::MENUNGGU_SPAREPART], true)) {
                        throw ValidationException::withMessages([
                            'activity' => self::ERROR_WRONG_STATUS,
                        ])->errorBag('activity');
                    }
                }

                $note = $this->parseNote($data['note'] ?? null);
                $durationMinutes = $this->parseDurationMinutes(
                    $data['duration_amount'] ?? null,
                    $data['duration_unit'] ?? null,
                );

                $storedPhotos = $this->storeActivityPhotos($photos);
                $storedNames = array_column($storedPhotos, 'stored_name');

                $activity = ServiceActivity::query()->create([
                    'service_id' => $freshService->id,
                    'activity_type' => ActivityType::WORK_PROGRESS,
                    'note' => $note,
                    'duration_minutes' => $durationMinutes,
                    'created_by' => $actor->id,
                ]);

                foreach ($storedPhotos as $photo) {
                    ServiceActivityPhoto::query()->create([
                        'activity_id' => $activity->id,
                        'stored_name' => $photo['stored_name'],
                        'original_name' => $photo['original_name'],
                        'mime_type' => $photo['mime_type'],
                        'size_bytes' => $photo['size_bytes'],
                        'public_token' => $photo['public_token'],
                    ]);
                }

                $prefix = $isClaimActivity ? 'Aktivitas claim garansi' : 'Aktivitas pengerjaan';
                $historyNote = "{$prefix}: {$note} · Durasi: ".self::formatDurationMinutes($durationMinutes).'.';

                $this->statusService->recordHistory(
                    service: $freshService,
                    status: $freshService->status,
                    note: $historyNote,
                    actor: $actor,
                );

                $freshService->updated_at = now();
                $freshService->save();

                return $activity->refresh()->load(['creator', 'photos']);
            });
        } catch (Throwable $exception) {
            if ($storedNames !== []) {
                $this->photoStorage->deleteMany($storedNames);
            }

            throw $exception;
        }
    }

    private function parseNote(mixed $raw): string
    {
        $note = is_scalar($raw) ? trim((string) $raw) : '';
        if (mb_strlen($note) < 3) {
            throw ValidationException::withMessages([
                'note' => 'Catatan aktivitas wajib diisi minimal 3 karakter.',
            ])->errorBag('activity');
        }

        return $note;
    }

    private function parseDurationMinutes(mixed $rawAmount, mixed $rawUnit): int
    {
        $amount = $this->parsePositiveInteger($rawAmount);
        if ($amount === null || $amount < 1 || $amount > 10000) {
            throw ValidationException::withMessages([
                'duration_amount' => 'Durasi pengerjaan harus berupa bilangan bulat antara 1 sampai 10000.',
            ])->errorBag('activity');
        }

        $unit = is_scalar($rawUnit) ? strtoupper(trim((string) $rawUnit)) : '';
        $multiplier = self::DURATION_UNIT_MULTIPLIERS[$unit] ?? null;

        if ($multiplier === null) {
            throw ValidationException::withMessages([
                'duration_unit' => 'Satuan durasi tidak valid.',
            ])->errorBag('activity');
        }

        return $amount * $multiplier;
    }

    private function parsePositiveInteger(mixed $value): ?int
    {
        if (is_bool($value) || $value === null) {
            return null;
        }

        if (is_int($value)) {
            return $value;
        }

        if (is_string($value)) {
            $trimmed = trim($value);
            if (preg_match('/^-?\d+$/', $trimmed) === 1) {
                return (int) $trimmed;
            }
        }

        return null;
    }

    /**
     * @param  array<int, UploadedFile>  $photos
     * @return array<int, array{stored_name: string, original_name: string, mime_type: string, size_bytes: int, public_token: string}>
     */
    private function storeActivityPhotos(array $photos): array
    {
        $files = array_values($photos);

        if (count($files) < 1) {
            throw ValidationException::withMessages([
                'photos' => self::ERROR_MIN_PHOTO,
            ])->errorBag('activity');
        }

        if (count($files) > PhotoStorage::MAX_FILES) {
            throw ValidationException::withMessages([
                'photos' => self::ERROR_MAX_PHOTO,
            ])->errorBag('activity');
        }

        try {
            return $this->photoStorage->storeMany($files);
        } catch (ValidationException $exception) {
            throw ValidationException::withMessages($exception->errors())->errorBag('activity');
        }
    }
}
