<?php

namespace App\Services;

use App\Enums\ApprovalStatus;
use App\Enums\ItemType;
use App\Enums\Role;
use App\Enums\ServiceStatus;
use App\Models\Service;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class DashboardService
{
    public const int QUEUE_LIMIT = 8;

    public const int LATEST_LIMIT = 5;

    public const int ASSIGNED_LIMIT = 8;

    public const int LATE_MINUTES = 2880;

    /** @var list<string> */
    public const array QUEUE_TABS = ['all', 'review', 'contact', 'handover'];

    /**
     * Definisi tab antrean tindak lanjut kantor (persis `QUEUE_FILTERS` di `DashboardPage.tsx`).
     *
     * @var list<array{key: string, label: string, statuses: string}>
     */
    public const array QUEUE_FILTERS = [
        [
            'key' => 'all',
            'label' => 'Semua',
            'statuses' => 'MENUNGGU_REVIEW_ADMIN,SELESAI,MENUNGGU_DIAMBIL',
        ],
        [
            'key' => 'review',
            'label' => 'Review diagnosis',
            'statuses' => 'MENUNGGU_REVIEW_ADMIN',
        ],
        [
            'key' => 'contact',
            'label' => 'Hubungi pelanggan',
            'statuses' => 'SELESAI',
        ],
        [
            'key' => 'handover',
            'label' => 'Serah terima',
            'statuses' => 'MENUNGGU_DIAMBIL',
        ],
    ];

    /**
     * Data ringkasan dashboard untuk peran kantor (Kepala Toko & Admin Service).
     *
     * @return array<string, mixed>
     *
     * @throws AuthorizationException
     */
    public function forOffice(User $user): array
    {
        if (! $user->isOffice()) {
            throw new AuthorizationException('Akses tidak diizinkan.');
        }

        $timezone = $this->timezone();
        $now = Carbon::now($timezone);
        $period = $now->format('Y-m');

        $monthStart = $now->copy()->startOfMonth();
        $nextMonthStart = $monthStart->copy()->addMonth();
        $prevMonthStart = $monthStart->copy()->subMonth();
        $todayStart = $now->copy()->startOfDay();
        $tomorrowStart = $todayStart->copy()->addDay();

        $ownerId = $user->role === Role::ADMIN_SERVICE ? $user->id : null;

        $countsRow = DB::table('services')
            ->when($ownerId !== null, fn ($query) => $query->where('created_by', $ownerId))
            ->selectRaw(
                '
                COALESCE(SUM(CASE WHEN status = ? THEN 1 ELSE 0 END), 0) AS masuk,
                COALESCE(SUM(CASE WHEN status = ? THEN 1 ELSE 0 END), 0) AS menunggu_review,
                COALESCE(SUM(CASE WHEN status = ? THEN 1 ELSE 0 END), 0) AS menunggu_persetujuan,
                COALESCE(SUM(CASE WHEN status IN (?, ?, ?) THEN 1 ELSE 0 END), 0) AS proses,
                COALESCE(SUM(CASE WHEN status = ? THEN 1 ELSE 0 END), 0) AS selesai,
                COALESCE(SUM(CASE WHEN status = ? THEN 1 ELSE 0 END), 0) AS menunggu_diambil,
                COALESCE(SUM(CASE WHEN status = ? THEN 1 ELSE 0 END), 0) AS diambil,
                COALESCE(SUM(CASE WHEN status IN (?, ?, ?) THEN 1 ELSE 0 END), 0) AS admin_action_count,
                COALESCE(SUM(CASE WHEN received_at >= ? AND received_at < ? THEN 1 ELSE 0 END), 0) AS month_received,
                COALESCE(SUM(CASE WHEN completed_at >= ? AND completed_at < ? THEN 1 ELSE 0 END), 0) AS month_completed,
                COALESCE(SUM(CASE WHEN received_at >= ? AND received_at < ? THEN 1 ELSE 0 END), 0) AS previous_month_received
                ',
                [
                    ServiceStatus::MASUK->value,
                    ServiceStatus::MENUNGGU_REVIEW_ADMIN->value,
                    ServiceStatus::MENUNGGU_PERSETUJUAN->value,
                    ServiceStatus::DICEK->value,
                    ServiceStatus::PROSES->value,
                    ServiceStatus::MENUNGGU_SPAREPART->value,
                    ServiceStatus::SELESAI->value,
                    ServiceStatus::MENUNGGU_DIAMBIL->value,
                    ServiceStatus::DIAMBIL->value,
                    ServiceStatus::MENUNGGU_REVIEW_ADMIN->value,
                    ServiceStatus::SELESAI->value,
                    ServiceStatus::MENUNGGU_DIAMBIL->value,
                    $monthStart->toDateTimeString(),
                    $nextMonthStart->toDateTimeString(),
                    $monthStart->toDateTimeString(),
                    $nextMonthStart->toDateTimeString(),
                    $prevMonthStart->toDateTimeString(),
                    $monthStart->toDateTimeString(),
                ],
            )
            ->first();

        $selesai = (int) ($countsRow->selesai ?? 0);
        $menungguDiambil = (int) ($countsRow->menunggu_diambil ?? 0);
        $monthReceived = (int) ($countsRow->month_received ?? 0);

        $reviewQueue = $this->fetchAdminQueueRows(
            [ServiceStatus::MENUNGGU_REVIEW_ADMIN->value],
            $ownerId,
            $now,
            $timezone,
        );
        $contactQueue = $this->fetchAdminQueueRows(
            [ServiceStatus::SELESAI->value],
            $ownerId,
            $now,
            $timezone,
        );
        $handoverQueue = $this->fetchAdminQueueRows(
            [ServiceStatus::MENUNGGU_DIAMBIL->value],
            $ownerId,
            $now,
            $timezone,
        );

        // Gabungan 3 antrean terlama (masing-masing maks 8) secara matematis selalu mencakup 8 terlama dari gabungannya.
        $allQueue = $reviewQueue
            ->concat($contactQueue)
            ->concat($handoverQueue)
            ->sort(static function (Service $a, Service $b): int {
                $aTime = $a->waiting_since instanceof Carbon ? $a->waiting_since->getTimestamp() : PHP_INT_MAX;
                $bTime = $b->waiting_since instanceof Carbon ? $b->waiting_since->getTimestamp() : PHP_INT_MAX;

                if ($aTime !== $bTime) {
                    return $aTime <=> $bTime;
                }

                return $a->id <=> $b->id;
            })
            ->take(self::QUEUE_LIMIT)
            ->values();

        $latest = Service::query()
            ->join('customers', 'customers.id', '=', 'services.customer_id')
            ->join('devices', 'devices.id', '=', 'services.device_id')
            ->when($ownerId !== null, fn ($query) => $query->where('services.created_by', $ownerId))
            ->select([
                'services.id',
                'services.service_code',
                'services.status',
                'services.received_at',
                'services.updated_at',
                'customers.name as customer_name',
                'devices.device_type',
                'devices.brand',
                'devices.model',
            ])
            ->orderByDesc('services.received_at')
            ->orderByDesc('services.id')
            ->limit(self::LATEST_LIMIT)
            ->get();

        $payload = [
            'period' => $period,
            'queueScope' => $ownerId !== null ? 'MINE' : 'ALL',
            'monthReceived' => $monthReceived,
            'monthCompleted' => (int) ($countsRow->month_completed ?? 0),
            'previousMonthReceived' => (int) ($countsRow->previous_month_received ?? 0),
            'masuk' => (int) ($countsRow->masuk ?? 0),
            'menungguReview' => (int) ($countsRow->menunggu_review ?? 0),
            'menungguPersetujuan' => (int) ($countsRow->menunggu_persetujuan ?? 0),
            'proses' => (int) ($countsRow->proses ?? 0),
            'selesai' => $selesai,
            'menungguDiambil' => $menungguDiambil,
            'selesaiMenungguDiambil' => $selesai + $menungguDiambil,
            'diambil' => (int) ($countsRow->diambil ?? 0),
            'adminActionCount' => (int) ($countsRow->admin_action_count ?? 0),
            'adminQueue' => [
                'all' => $allQueue,
                'review' => $reviewQueue,
                'contact' => $contactQueue,
                'handover' => $handoverQueue,
            ],
            'latest' => $latest,
        ];

        if ($user->isKepalaToko()) {
            $incomeRow = DB::table('payments')
                ->where('paid_at', '>=', $prevMonthStart->toDateTimeString())
                ->where('paid_at', '<', $nextMonthStart->toDateTimeString())
                ->selectRaw(
                    "
                    COALESCE(SUM(CASE WHEN paid_at >= ? AND paid_at < ? THEN (CASE WHEN payment_type = 'REFUND' THEN -amount ELSE amount END) ELSE 0 END), 0) AS monthly_service_income,
                    COALESCE(SUM(CASE WHEN paid_at >= ? AND paid_at < ? THEN (CASE WHEN payment_type = 'REFUND' THEN -amount ELSE amount END) ELSE 0 END), 0) AS previous_monthly_income
                    ",
                    [
                        $monthStart->toDateTimeString(),
                        $nextMonthStart->toDateTimeString(),
                        $prevMonthStart->toDateTimeString(),
                        $monthStart->toDateTimeString(),
                    ],
                )
                ->first();

            $payload['monthlyServiceIncome'] = (int) ($incomeRow->monthly_service_income ?? 0);
            $payload['previousMonthlyIncome'] = (int) ($incomeRow->previous_monthly_income ?? 0);
        } else {
            $paymentsTodayRow = DB::table('payments as p')
                ->join('services as s', 's.id', '=', 'p.service_id')
                ->where('s.created_by', $user->id)
                ->where('p.paid_at', '>=', $todayStart->toDateTimeString())
                ->where('p.paid_at', '<', $tomorrowStart->toDateTimeString())
                ->selectRaw(
                    "
                    COALESCE(SUM(CASE WHEN p.payment_type = 'REFUND' THEN -p.amount ELSE p.amount END), 0) AS total,
                    COUNT(*) AS count
                    ",
                )
                ->first();

            $payload['myMonthIntake'] = $monthReceived;
            $payload['myPaymentsToday'] = [
                'total' => (int) ($paymentsTodayRow->total ?? 0),
                'count' => (int) ($paymentsTodayRow->count ?? 0),
            ];
        }

        return $payload;
    }

    /**
     * Data ringkasan dashboard untuk peran Teknisi.
     *
     * @return array<string, mixed>
     *
     * @throws AuthorizationException
     */
    public function forTechnician(User $user): array
    {
        if (! $user->isTechnician()) {
            throw new AuthorizationException('Akses tidak diizinkan.');
        }

        $timezone = $this->timezone();
        $now = Carbon::now($timezone);
        $period = $now->format('Y-m');

        $monthStart = $now->copy()->startOfMonth();
        $nextMonthStart = $monthStart->copy()->addMonth();

        $countsRow = DB::table('services')
            ->where('technician_id', $user->id)
            ->selectRaw(
                '
                COALESCE(SUM(CASE WHEN status NOT IN (?, ?, ?, ?, ?) THEN 1 ELSE 0 END), 0) AS active_tickets,
                COALESCE(SUM(CASE WHEN status IN (?, ?) THEN 1 ELSE 0 END), 0) AS needs_check,
                COALESCE(SUM(CASE WHEN status = ? THEN 1 ELSE 0 END), 0) AS waiting_approval,
                COALESCE(SUM(CASE WHEN status IN (?, ?) THEN 1 ELSE 0 END), 0) AS in_progress,
                COALESCE(SUM(CASE WHEN completed_at >= ? AND completed_at < ? THEN 1 ELSE 0 END), 0) AS month_completed
                ',
                [
                    ServiceStatus::SELESAI->value,
                    ServiceStatus::MENUNGGU_DIAMBIL->value,
                    ServiceStatus::DIAMBIL->value,
                    ServiceStatus::DIBATALKAN->value,
                    ServiceStatus::DITOLAK_PELANGGAN->value,
                    ServiceStatus::MASUK->value,
                    ServiceStatus::DICEK->value,
                    ServiceStatus::MENUNGGU_PERSETUJUAN->value,
                    ServiceStatus::PROSES->value,
                    ServiceStatus::MENUNGGU_SPAREPART->value,
                    $monthStart->toDateTimeString(),
                    $nextMonthStart->toDateTimeString(),
                ],
            )
            ->first();

        $approvedItems = DB::table('service_items')
            ->selectRaw('service_id, COUNT(*) AS approved_count, COALESCE(SUM(subtotal), 0) AS approved_total')
            ->where('item_type', ItemType::SERVICE->value)
            ->where('approval_status', ApprovalStatus::APPROVED->value)
            ->groupBy('service_id');

        $monthServiceValue = (int) DB::table('services as s')
            ->leftJoinSub($approvedItems, 'si', 'si.service_id', '=', 's.id')
            ->where('s.technician_id', $user->id)
            ->where('s.completed_at', '>=', $monthStart->toDateTimeString())
            ->where('s.completed_at', '<', $nextMonthStart->toDateTimeString())
            ->selectRaw(
                'COALESCE(SUM(CASE WHEN COALESCE(si.approved_count, 0) > 0 THEN COALESCE(si.approved_total, 0) ELSE COALESCE(s.estimated_cost, 0) END), 0) AS total',
            )
            ->value('total');

        $reviewsRow = DB::table('service_reviews')
            ->where('technician_id', $user->id)
            ->where('created_at', '>=', $monthStart->toDateTimeString())
            ->where('created_at', '<', $nextMonthStart->toDateTimeString())
            ->selectRaw('COUNT(*) AS total, AVG(rating) AS average')
            ->first();

        $assignedTickets = Service::query()
            ->join('customers', 'customers.id', '=', 'services.customer_id')
            ->join('devices', 'devices.id', '=', 'services.device_id')
            ->where('services.technician_id', $user->id)
            ->whereIn('services.status', [
                ServiceStatus::MASUK->value,
                ServiceStatus::DICEK->value,
                ServiceStatus::PROSES->value,
                ServiceStatus::MENUNGGU_SPAREPART->value,
            ])
            ->select([
                'services.id',
                'services.service_code',
                'services.status',
                'services.received_at',
                'services.updated_at',
                'customers.name as customer_name',
                'devices.device_type',
                'devices.brand',
                'devices.model',
            ])
            ->orderByDesc('services.updated_at')
            ->orderByDesc('services.id')
            ->limit(self::ASSIGNED_LIMIT)
            ->get();

        return [
            'period' => $period,
            'activeTickets' => (int) ($countsRow->active_tickets ?? 0),
            'needsCheck' => (int) ($countsRow->needs_check ?? 0),
            'waitingApproval' => (int) ($countsRow->waiting_approval ?? 0),
            'inProgress' => (int) ($countsRow->in_progress ?? 0),
            'monthCompleted' => (int) ($countsRow->month_completed ?? 0),
            'monthServiceValue' => $monthServiceValue,
            'monthReviewCount' => (int) ($reviewsRow->total ?? 0),
            'monthAvgRating' => $reviewsRow?->average !== null
                ? round((float) $reviewsRow->average, 1)
                : null,
            'assignedTickets' => $assignedTickets,
        ];
    }

    /**
     * Ambil baris antrean tindak lanjut kantor, urut paling lama menunggu di atas.
     *
     * @param  list<string>  $statuses
     * @return Collection<int, Service>
     */
    private function fetchAdminQueueRows(
        array $statuses,
        ?int $ownerId,
        Carbon $now,
        string $timezone,
        int $limit = self::QUEUE_LIMIT,
    ): Collection {
        $waitingSinceSql = 'COALESCE((SELECT MAX(h.created_at) FROM service_status_history h WHERE h.service_id = services.id AND h.status = services.status), services.updated_at)';

        $rows = Service::query()
            ->join('customers', 'customers.id', '=', 'services.customer_id')
            ->join('devices', 'devices.id', '=', 'services.device_id')
            ->whereIn('services.status', $statuses)
            ->when($ownerId !== null, fn ($query) => $query->where('services.created_by', $ownerId))
            ->select([
                'services.id',
                'services.service_code',
                'services.status',
                'services.received_at',
                'services.updated_at',
                'customers.name as customer_name',
                'devices.device_type',
                'devices.brand',
                'devices.model',
                DB::raw("{$waitingSinceSql} AS waiting_since"),
            ])
            ->orderByRaw('waiting_since ASC, services.id ASC')
            ->limit($limit)
            ->get();

        foreach ($rows as $row) {
            $rawWaitingSince = $row->getRawOriginal('waiting_since');
            $waitingSince = is_string($rawWaitingSince) && $rawWaitingSince !== ''
                ? Carbon::parse($rawWaitingSince, $timezone)
                : null;
            $waitingMinutes = $waitingSince !== null
                ? max(0, (int) round($waitingSince->diffInSeconds($now, false) / 60))
                : null;

            $row->setAttribute('waiting_since', $waitingSince);
            $row->setAttribute('waiting_minutes', $waitingMinutes);
        }

        return $rows;
    }

    private function timezone(): string
    {
        return (string) config('app.timezone', 'Asia/Makassar');
    }
}
