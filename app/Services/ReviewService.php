<?php

namespace App\Services;

use App\Enums\AdminServiceRating;
use App\Enums\ReviewResolution;
use App\Models\Service;
use App\Models\ServiceReview;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

class ReviewService
{
    /**
     * Simpan ulasan pelanggan secara atomik (satu ulasan per tiket, hanya pada status DIAMBIL).
     *
     * @param  array{rating: int, resolution: string|ReviewResolution, admin_service: string|AdminServiceRating, comment?: ?string}  $data
     */
    public function submit(Service $service, array $data): ServiceReview
    {
        $rating = (int) $data['rating'];
        $resolution = $data['resolution'] instanceof ReviewResolution
            ? $data['resolution']
            : ReviewResolution::from((string) $data['resolution']);
        $adminService = $data['admin_service'] instanceof AdminServiceRating
            ? $data['admin_service']
            : AdminServiceRating::from((string) $data['admin_service']);
        $rawComment = isset($data['comment']) && is_scalar($data['comment'])
            ? trim((string) $data['comment'])
            : '';
        $comment = $rawComment !== '' ? $rawComment : null;

        try {
            return DB::transaction(function () use ($service, $rating, $resolution, $adminService, $comment): ServiceReview {
                $freshService = Service::query()->lockForUpdate()->find($service->id);
                if ($freshService === null) {
                    throw new NotFoundHttpException('Data tracking tidak ditemukan.');
                }

                if ($freshService->status->value !== 'DIAMBIL') {
                    throw new ConflictHttpException('Ulasan dapat diberikan setelah perangkat diambil.');
                }

                $alreadyExists = ServiceReview::query()
                    ->where('service_id', $freshService->id)
                    ->lockForUpdate()
                    ->exists();

                if ($alreadyExists) {
                    throw new ConflictHttpException('Ulasan untuk tiket ini sudah dikirim.');
                }

                return ServiceReview::query()->create([
                    'service_id' => $freshService->id,
                    'rating' => $rating,
                    'resolution' => $resolution,
                    'admin_service' => $adminService,
                    'comment' => $comment,
                    'technician_id' => $freshService->technician_id,
                ]);
            });
        } catch (QueryException $exception) {
            if ($this->isUniqueViolation($exception)) {
                throw new ConflictHttpException('Ulasan untuk tiket ini sudah dikirim.', $exception);
            }

            throw $exception;
        }
    }

    private function isUniqueViolation(QueryException $exception): bool
    {
        $sqlState = (string) ($exception->errorInfo[0] ?? $exception->getCode());
        $driverCode = (int) ($exception->errorInfo[1] ?? 0);
        $message = $exception->getMessage();

        return $sqlState === '23000'
            || $driverCode === 1062
            || str_contains($message, 'UNIQUE')
            || str_contains($message, 'Duplicate entry');
    }
}
