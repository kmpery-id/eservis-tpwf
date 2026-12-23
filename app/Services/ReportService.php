<?php

namespace App\Services;

use App\Enums\AdminServiceRating;
use App\Enums\ApprovalStatus;
use App\Enums\ItemType;
use App\Enums\PaymentMethod;
use App\Enums\PaymentType;
use App\Enums\ReviewResolution;
use App\Enums\Role;
use App\Enums\ServiceStatus;
use App\Models\Payment;
use App\Models\Service;
use App\Models\ServiceReview;
use App\Models\User;
use App\Support\ActorLabel;
use App\Support\Format;
use App\Support\ReviewMeta;
use App\Support\StatusLabel;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\JoinClause;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ReportService
{
    public const string EXPORT_SERVICES = 'services';

    public const string EXPORT_TECHNICIANS = 'technicians';

    public const string EXPORT_PAYMENTS = 'payments';

    public const string EXPORT_REVIEWS = 'reviews';

    /**
     * @var list<string>
     */
    public const array EXPORT_TYPES = [
        self::EXPORT_SERVICES,
        self::EXPORT_TECHNICIANS,
        self::EXPORT_PAYMENTS,
        self::EXPORT_REVIEWS,
    ];

    /**
     * Status yang dihitung selesai (identik `server.ts` & `ReportsPage.tsx`).
     *
     * @var list<string>
     */
    public const array FINISHED_STATUSES = [
        ServiceStatus::SELESAI->value,
        ServiceStatus::MENUNGGU_DIAMBIL->value,
        ServiceStatus::DIAMBIL->value,
    ];

    /**
     * Status tertutup (di luar masih proses).
     *
     * @var list<string>
     */
    public const array CLOSED_STATUSES = [
        ServiceStatus::SELESAI->value,
        ServiceStatus::MENUNGGU_DIAMBIL->value,
        ServiceStatus::DIAMBIL->value,
        ServiceStatus::DITOLAK_PELANGGAN->value,
        ServiceStatus::DIBATALKAN->value,
    ];

    /**
     * Opsi status filter laporan persis `ReportsPage.tsx`.
     *
     * @var array<string, string>
     */
    public const array STATUS_OPTIONS = [
        '' => 'Semua Status',
        ServiceStatus::MASUK->value => 'Masuk',
        ServiceStatus::DICEK->value => 'Sedang Diperiksa',
        ServiceStatus::MENUNGGU_REVIEW_ADMIN->value => 'Menunggu Review Admin',
        ServiceStatus::MENUNGGU_PERSETUJUAN->value => 'Menunggu Persetujuan',
        ServiceStatus::PROSES->value => 'Dalam Proses',
        ServiceStatus::MENUNGGU_SPAREPART->value => 'Menunggu Komponen',
        ServiceStatus::SELESAI->value => 'Selesai',
        ServiceStatus::MENUNGGU_DIAMBIL->value => 'Menunggu Diambil',
        ServiceStatus::DIAMBIL->value => 'Diambil',
        ServiceStatus::DITOLAK_PELANGGAN->value => 'Ditolak Pelanggan',
        ServiceStatus::DIBATALKAN->value => 'Dibatalkan',
        ServiceStatus::CLAIM_GARANSI->value => 'Claim Garansi',
    ];

    /**
     * Ringkasan laporan lengkap Kepala Toko (SPEC 06 & `GET /api/reports/summary`).
     *
     * @param  array<string, mixed>  $rawFilters
     * @return array{
     *     business: array<string, mixed>,
     *     generatedAt: Carbon,
     *     filters: array{dateFrom: ?string, dateTo: ?string, status: ?string, technicianId: ?int},
     *     services: Collection<int, Service>,
     *     financialSummaries: array<int, FinancialSummary>,
     *     stats: array{total: int, finished: int, pickedUp: int, inProgress: int, finishedPercent: int},
     *     reviewSummary: array{
     *         total: int,
     *         average: float,
     *         eligible: int,
     *         distribution: list<array{rating: int, total: int}>,
     *         resolution: array{RESOLVED: int, PARTIAL: int, UNRESOLVED: int},
     *         adminService: array{GOOD: int, FAIR: int, POOR: int}
     *     },
     *     reviews: Collection<int, ServiceReview>,
     *     technicianSummary: list<array{id: int, technician_name: string, total_service: int, selesai: int, masih_proses: int, percent: int}>,
     *     statusCounts: list<array{status: string, label: string, total: int}>,
     *     income: int,
     *     latestPayments: Collection<int, Payment>,
     *     payments: Collection<int, Payment>,
     *     paymentReceiverNames: array<int, string>
     * }
     *
     * @throws ValidationException
     */
    public function summary(array $rawFilters = []): array
    {
        $filters = $this->normalizeFilters($rawFilters);
        $timezone = (string) config('app.timezone', 'Asia/Makassar');

        $fromDateTime = $filters['dateFrom'] !== null
            ? Carbon::createFromFormat('!Y-m-d', $filters['dateFrom'], $timezone)->startOfDay()
            : null;
        $toExclusiveDateTime = $filters['dateTo'] !== null
            ? Carbon::createFromFormat('!Y-m-d', $filters['dateTo'], $timezone)->addDay()->startOfDay()
            : null;

        $services = $this->fetchServices($filters, $fromDateTime, $toExclusiveDateTime);
        $financialSummaries = FinancialSummary::forServices($services);

        $totalServices = $services->count();
        $finishedServices = $services->filter(
            static fn (Service $service): bool => in_array($service->status->value, self::FINISHED_STATUSES, true),
        )->count();
        $pickedUpServices = $services->filter(
            static fn (Service $service): bool => $service->status === ServiceStatus::DIAMBIL,
        )->count();
        $inProgressServices = $services->filter(
            static fn (Service $service): bool => ! in_array($service->status->value, self::CLOSED_STATUSES, true),
        )->count();

        $reviews = $this->fetchReviews($filters, $fromDateTime, $toExclusiveDateTime);
        $reviewSummary = $this->buildReviewSummary($reviews, $pickedUpServices);

        $technicianSummary = $this->fetchTechnicianSummary($filters, $fromDateTime, $toExclusiveDateTime);
        $statusCounts = $this->fetchStatusCounts($filters, $fromDateTime, $toExclusiveDateTime);
        $income = $this->fetchNetIncome($fromDateTime, $toExclusiveDateTime);
        $payments = $this->fetchPayments($fromDateTime, $toExclusiveDateTime);

        $paymentReceiverNames = [];
        foreach ($payments as $payment) {
            $paymentReceiverNames[$payment->id] = ActorLabel::name(
                $payment->receiver,
                $payment->service?->creator,
            );
        }

        return [
            'business' => (array) config('business', []),
            'generatedAt' => now($timezone),
            'filters' => $filters,
            'services' => $services,
            'financialSummaries' => $financialSummaries,
            'stats' => [
                'total' => $totalServices,
                'finished' => $finishedServices,
                'pickedUp' => $pickedUpServices,
                'inProgress' => $inProgressServices,
                'finishedPercent' => $totalServices > 0
                    ? (int) round(($finishedServices / $totalServices) * 100)
                    : 0,
            ],
            'reviewSummary' => $reviewSummary,
            'reviews' => $reviews,
            'technicianSummary' => $technicianSummary,
            'statusCounts' => $statusCounts,
            'income' => $income,
            'latestPayments' => $payments->take(10)->values(),
            'payments' => $payments,
            'paymentReceiverNames' => $paymentReceiverNames,
        ];
    }

    /**
     * Daftar semua teknisi (urut nama) untuk pilihan filter laporan.
     *
     * @return Collection<int, User>
     */
    public function technicians(): Collection
    {
        return User::query()
            ->where('role', Role::TEKNISI->value)
            ->orderBy('name')
            ->get(['id', 'name', 'is_active']);
    }

    /**
     * Susun konten CSV (UTF-8 + BOM) + nama berkas untuk tipe ekspor.
     *
     * @param  array<string, mixed>  $rawFilters
     * @return array{filename: string, content: string}
     *
     * @throws ValidationException
     */
    public function buildCsv(string $type, array $rawFilters = []): array
    {
        $report = $this->summary($rawFilters);
        $dateStamp = $report['generatedAt']->format('Ymd');
        $filename = "laporan-{$type}-{$dateStamp}.csv";

        [$headers, $rows] = match ($type) {
            self::EXPORT_SERVICES => $this->serviceCsvPayload($report),
            self::EXPORT_TECHNICIANS => $this->technicianCsvPayload($report),
            self::EXPORT_PAYMENTS => $this->paymentCsvPayload($report),
            self::EXPORT_REVIEWS => $this->reviewCsvPayload($report),
            default => throw new \InvalidArgumentException("Tipe ekspor tidak dikenal: {$type}"),
        };

        $lines = [self::csvRow($headers)];
        foreach ($rows as $row) {
            $lines[] = self::csvRow($row);
        }

        return [
            'filename' => $filename,
            'content' => "\xEF\xBB\xBF".implode("\n", $lines),
        ];
    }

    public static function csvValue(mixed $value): string
    {
        $string = (string) ($value ?? '');

        return '"'.str_replace('"', '""', $string).'"';
    }

    /**
     * @param  list<mixed>  $row
     */
    public static function csvRow(array $row): string
    {
        return implode(',', array_map(self::csvValue(...), $row));
    }

    public static function periodLabel(?string $dateFrom, ?string $dateTo): string
    {
        if ($dateFrom !== null && $dateTo !== null) {
            return $dateFrom === $dateTo
                ? Format::longDateText($dateFrom)
                : Format::longDateText($dateFrom).' sampai '.Format::longDateText($dateTo);
        }

        if ($dateFrom !== null) {
            return 'Mulai '.Format::longDateText($dateFrom);
        }

        if ($dateTo !== null) {
            return 'Sampai '.Format::longDateText($dateTo);
        }

        return 'Semua periode';
    }

    public static function paymentTypeLabel(PaymentType|string $type): string
    {
        $value = $type instanceof PaymentType ? $type->value : $type;

        return match ($value) {
            PaymentType::DP->value => 'DP',
            PaymentType::PAYMENT->value => 'Pembayaran',
            PaymentType::FINAL_PAYMENT->value => 'Pelunasan',
            PaymentType::REFUND->value => 'Refund/Koreksi',
            default => $value,
        };
    }

    public static function paymentMethodLabel(PaymentMethod|string $method): string
    {
        $value = $method instanceof PaymentMethod ? $method->value : $method;

        return match ($value) {
            PaymentMethod::CASH->value => 'Tunai',
            PaymentMethod::TRANSFER->value => 'Transfer',
            PaymentMethod::QRIS->value => 'QRIS',
            default => $value,
        };
    }

    public static function signedAmount(Payment $payment): int
    {
        return $payment->payment_type === PaymentType::REFUND
            ? -$payment->amount
            : $payment->amount;
    }

    public static function deviceText(Service $service): string
    {
        $device = $service->device;
        if ($device === null) {
            return '-';
        }

        return trim(implode(' ', array_filter([
            $device->device_type,
            $device->brand,
            $device->model,
        ], static fn (?string $part): bool => $part !== null && trim($part) !== '')));
    }

    /**
     * Normalisasi dan validasi filter laporan (`dateFrom` ≤ `dateTo`).
     *
     * @param  array<string, mixed>  $rawFilters
     * @return array{dateFrom: ?string, dateTo: ?string, status: ?string, technicianId: ?int}
     *
     * @throws ValidationException
     */
    public function normalizeFilters(array $rawFilters): array
    {
        $errors = [];

        $dateFrom = $this->parseDateField($rawFilters['dateFrom'] ?? null, 'dateFrom', 'Tanggal mulai', $errors);
        $dateTo = $this->parseDateField($rawFilters['dateTo'] ?? null, 'dateTo', 'Tanggal akhir', $errors);

        if ($dateFrom !== null && $dateTo !== null && $dateFrom > $dateTo) {
            $errors['dateTo'] = 'Tanggal akhir tidak boleh sebelum tanggal mulai.';
        }

        $status = null;
        $rawStatus = $rawFilters['status'] ?? null;
        if ($rawStatus instanceof ServiceStatus) {
            $status = $rawStatus->value;
        } elseif (is_scalar($rawStatus) && trim((string) $rawStatus) !== '') {
            $candidate = trim((string) $rawStatus);
            if (! in_array($candidate, ServiceStatusService::validValues(), true)) {
                $errors['status'] = 'Status filter tidak valid.';
            } else {
                $status = $candidate;
            }
        }

        $technicianId = null;
        $rawTechId = $rawFilters['technicianId'] ?? null;
        if (is_scalar($rawTechId) && trim((string) $rawTechId) !== '') {
            $trimmedTech = trim((string) $rawTechId);
            if (! ctype_digit($trimmedTech) || (int) $trimmedTech <= 0) {
                $errors['technicianId'] = 'Filter teknisi tidak valid.';
            } else {
                $technicianId = (int) $trimmedTech;
            }
        }

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        return [
            'dateFrom' => $dateFrom,
            'dateTo' => $dateTo,
            'status' => $status,
            'technicianId' => $technicianId,
        ];
    }

    /**
     * @param  array<string, string>  $errors
     */
    private function parseDateField(mixed $raw, string $key, string $label, array &$errors): ?string
    {
        if ($raw === null || (is_scalar($raw) && trim((string) $raw) === '')) {
            return null;
        }

        if (! is_scalar($raw)) {
            $errors[$key] = "{$label} harus berformat YYYY-MM-DD.";

            return null;
        }

        $trimmed = trim((string) $raw);
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $trimmed) !== 1) {
            $errors[$key] = "{$label} harus berformat YYYY-MM-DD.";

            return null;
        }

        $parsed = Carbon::createFromFormat('!Y-m-d', $trimmed);
        if ($parsed === false || $parsed->format('Y-m-d') !== $trimmed) {
            $errors[$key] = "{$label} tidak valid.";

            return null;
        }

        return $trimmed;
    }

    /**
     * @param  array{dateFrom: ?string, dateTo: ?string, status: ?string, technicianId: ?int}  $filters
     * @return Collection<int, Service>
     */
    private function fetchServices(array $filters, ?Carbon $from, ?Carbon $toExclusive): Collection
    {
        $itemAggregates = DB::table('service_items')
            ->selectRaw('service_id, COUNT(*) AS approved_service_count, COALESCE(SUM(subtotal), 0) AS approved_service_cost')
            ->where('item_type', ItemType::SERVICE->value)
            ->where('approval_status', ApprovalStatus::APPROVED->value)
            ->groupBy('service_id');

        $paymentAggregates = DB::table('payments')
            ->selectRaw("service_id, COALESCE(SUM(CASE WHEN payment_type = 'REFUND' THEN -amount ELSE amount END), 0) AS paid_amount")
            ->groupBy('service_id');

        $query = Service::query()
            ->with(['customer', 'device', 'technician'])
            ->leftJoinSub($itemAggregates, 'fin_items', 'fin_items.service_id', '=', 'services.id')
            ->leftJoinSub($paymentAggregates, 'fin_payments', 'fin_payments.service_id', '=', 'services.id')
            ->select([
                'services.*',
                DB::raw('COALESCE(fin_items.approved_service_count, 0) AS approved_service_count'),
                DB::raw('COALESCE(fin_items.approved_service_cost, 0) AS approved_service_cost'),
                DB::raw('COALESCE(fin_payments.paid_amount, 0) AS paid_amount'),
            ]);

        $this->applyServiceFilters($query, $filters, $from, $toExclusive);

        return $query
            ->orderByDesc('services.received_at')
            ->orderByDesc('services.id')
            ->get();
    }

    /**
     * @param  array{dateFrom: ?string, dateTo: ?string, status: ?string, technicianId: ?int}  $filters
     * @return Collection<int, ServiceReview>
     */
    private function fetchReviews(array $filters, ?Carbon $from, ?Carbon $toExclusive): Collection
    {
        $query = ServiceReview::query()
            ->with(['service.customer', 'technician'])
            ->join('services', 'services.id', '=', 'service_reviews.service_id')
            ->select('service_reviews.*');

        $this->applyServiceFilters($query, $filters, $from, $toExclusive);

        return $query
            ->orderByDesc('service_reviews.created_at')
            ->orderByDesc('service_reviews.id')
            ->get();
    }

    /**
     * @param  Collection<int, ServiceReview>  $reviews
     * @return array{
     *     total: int,
     *     average: float,
     *     eligible: int,
     *     distribution: list<array{rating: int, total: int}>,
     *     resolution: array{RESOLVED: int, PARTIAL: int, UNRESOLVED: int},
     *     adminService: array{GOOD: int, FAIR: int, POOR: int}
     * }
     */
    private function buildReviewSummary(Collection $reviews, int $eligible): array
    {
        $total = $reviews->count();
        $average = $total > 0
            ? round($reviews->sum('rating') / $total, 1)
            : 0.0;

        $distribution = [];
        foreach ([5, 4, 3, 2, 1] as $rating) {
            $distribution[] = [
                'rating' => $rating,
                'total' => $reviews->where('rating', $rating)->count(),
            ];
        }

        $resolution = [
            ReviewResolution::RESOLVED->value => 0,
            ReviewResolution::PARTIAL->value => 0,
            ReviewResolution::UNRESOLVED->value => 0,
        ];
        foreach ($reviews as $review) {
            $key = $review->resolution?->value;
            if ($key !== null && array_key_exists($key, $resolution)) {
                $resolution[$key]++;
            }
        }

        $adminService = [
            AdminServiceRating::GOOD->value => 0,
            AdminServiceRating::FAIR->value => 0,
            AdminServiceRating::POOR->value => 0,
        ];
        foreach ($reviews as $review) {
            $key = $review->admin_service?->value;
            if ($key !== null && array_key_exists($key, $adminService)) {
                $adminService[$key]++;
            }
        }

        return [
            'total' => $total,
            'average' => $average,
            'eligible' => $eligible,
            'distribution' => $distribution,
            'resolution' => $resolution,
            'adminService' => $adminService,
        ];
    }

    /**
     * Semua teknisi termasuk yang memiliki 0 tiket (LEFT JOIN + GROUP BY).
     *
     * @param  array{dateFrom: ?string, dateTo: ?string, status: ?string, technicianId: ?int}  $filters
     * @return list<array{id: int, technician_name: string, total_service: int, selesai: int, masih_proses: int, percent: int}>
     */
    private function fetchTechnicianSummary(array $filters, ?Carbon $from, ?Carbon $toExclusive): array
    {
        $finishedSql = "'".implode("','", self::FINISHED_STATUSES)."'";
        $closedSql = "'".implode("','", self::CLOSED_STATUSES)."'";

        $rows = DB::table('users')
            ->leftJoin('services', function (JoinClause $join) use ($filters, $from, $toExclusive): void {
                $join->on('services.technician_id', '=', 'users.id');

                if ($from !== null) {
                    $join->where('services.received_at', '>=', $from);
                }
                if ($toExclusive !== null) {
                    $join->where('services.received_at', '<', $toExclusive);
                }
                if ($filters['status'] !== null) {
                    $join->where('services.status', '=', $filters['status']);
                }
                if ($filters['technicianId'] !== null) {
                    $join->where('services.technician_id', '=', $filters['technicianId']);
                }
            })
            ->where('users.role', Role::TEKNISI->value)
            ->groupBy('users.id', 'users.name')
            ->orderBy('users.name')
            ->selectRaw("
                users.id,
                users.name AS technician_name,
                COUNT(services.id) AS total_service,
                COALESCE(SUM(CASE WHEN services.status IN ({$finishedSql}) THEN 1 ELSE 0 END), 0) AS selesai,
                COALESCE(SUM(CASE WHEN services.id IS NOT NULL AND services.status NOT IN ({$closedSql}) THEN 1 ELSE 0 END), 0) AS masih_proses
            ")
            ->get();

        $summary = [];
        foreach ($rows as $row) {
            $total = (int) $row->total_service;
            $selesai = (int) $row->selesai;

            $summary[] = [
                'id' => (int) $row->id,
                'technician_name' => (string) $row->technician_name,
                'total_service' => $total,
                'selesai' => $selesai,
                'masih_proses' => (int) $row->masih_proses,
                'percent' => $total > 0 ? (int) round(($selesai / $total) * 100) : 0,
            ];
        }

        return $summary;
    }

    /**
     * Hitung jumlah tiket per status dengan kueri agregat.
     *
     * @param  array{dateFrom: ?string, dateTo: ?string, status: ?string, technicianId: ?int}  $filters
     * @return list<array{status: string, label: string, total: int}>
     */
    private function fetchStatusCounts(array $filters, ?Carbon $from, ?Carbon $toExclusive): array
    {
        $query = DB::table('services')
            ->selectRaw('services.status, COUNT(*) AS total');

        if ($from !== null) {
            $query->where('services.received_at', '>=', $from);
        }
        if ($toExclusive !== null) {
            $query->where('services.received_at', '<', $toExclusive);
        }
        if ($filters['status'] !== null) {
            $query->where('services.status', $filters['status']);
        }
        if ($filters['technicianId'] !== null) {
            $query->where('services.technician_id', $filters['technicianId']);
        }

        $rows = $query
            ->groupBy('services.status')
            ->orderBy('services.status')
            ->get();

        $result = [];
        foreach ($rows as $row) {
            $status = (string) $row->status;
            $result[] = [
                'status' => $status,
                'label' => StatusLabel::text($status),
                'total' => (int) $row->total,
            ];
        }

        return $result;
    }

    /**
     * Pendapatan bersih berdasarkan `paid_at` (REFUND dikurangkan).
     */
    private function fetchNetIncome(?Carbon $from, ?Carbon $toExclusive): int
    {
        $query = DB::table('payments')
            ->selectRaw("COALESCE(SUM(CASE WHEN payment_type = 'REFUND' THEN -amount ELSE amount END), 0) AS total");

        if ($from !== null) {
            $query->where('paid_at', '>=', $from);
        }
        if ($toExclusive !== null) {
            $query->where('paid_at', '<', $toExclusive);
        }

        return (int) ($query->value('total') ?? 0);
    }

    /**
     * Semua pembayaran terfilter berdasarkan `paid_at` tanpa N+1.
     *
     * @return Collection<int, Payment>
     */
    private function fetchPayments(?Carbon $from, ?Carbon $toExclusive): Collection
    {
        $query = Payment::query()
            ->with(['service.customer', 'service.creator', 'receiver']);

        if ($from !== null) {
            $query->where('paid_at', '>=', $from);
        }
        if ($toExclusive !== null) {
            $query->where('paid_at', '<', $toExclusive);
        }

        return $query
            ->orderByDesc('paid_at')
            ->orderByDesc('id')
            ->get();
    }

    /**
     * @template TModel of \Illuminate\Database\Eloquent\Model
     *
     * @param  Builder<TModel>  $query
     * @param  array{dateFrom: ?string, dateTo: ?string, status: ?string, technicianId: ?int}  $filters
     */
    private function applyServiceFilters(Builder $query, array $filters, ?Carbon $from, ?Carbon $toExclusive): void
    {
        if ($from !== null) {
            $query->where('services.received_at', '>=', $from);
        }
        if ($toExclusive !== null) {
            $query->where('services.received_at', '<', $toExclusive);
        }
        if ($filters['status'] !== null) {
            $query->where('services.status', $filters['status']);
        }
        if ($filters['technicianId'] !== null) {
            $query->where('services.technician_id', $filters['technicianId']);
        }
    }

    /**
     * @param  array<string, mixed>  $report
     * @return array{0: list<string>, 1: list<list<mixed>>}
     */
    private function serviceCsvPayload(array $report): array
    {
        $timezone = (string) config('app.timezone', 'Asia/Makassar');
        $headers = ['Kode Service', 'Tanggal', 'Pelanggan', 'Perangkat', 'Teknisi', 'Status', 'Status Pembayaran'];
        $rows = [];

        /** @var Collection<int, Service> $services */
        $services = $report['services'];
        /** @var array<int, FinancialSummary> $summaries */
        $summaries = $report['financialSummaries'];

        foreach ($services as $service) {
            $summary = $summaries[$service->id];
            $rows[] = [
                $service->service_code,
                $service->received_at?->timezone($timezone)->format('Y-m-d H:i:s') ?? '',
                $service->customer?->name ?? '-',
                self::deviceText($service),
                $service->technician?->name ?? '-',
                StatusLabel::text($service->status),
                StatusLabel::text($summary->paymentStatus),
            ];
        }

        return [$headers, $rows];
    }

    /**
     * @param  array<string, mixed>  $report
     * @return array{0: list<string>, 1: list<list<mixed>>}
     */
    private function technicianCsvPayload(array $report): array
    {
        $headers = ['Teknisi', 'Jumlah Service', 'Selesai', 'Masih Proses', 'Penyelesaian'];
        $rows = [];

        foreach ($report['technicianSummary'] as $row) {
            $rows[] = [
                $row['technician_name'],
                $row['total_service'],
                $row['selesai'],
                $row['masih_proses'],
                $row['total_service'] > 0 ? $row['percent'].'%' : '-',
            ];
        }

        return [$headers, $rows];
    }

    /**
     * @param  array<string, mixed>  $report
     * @return array{0: list<string>, 1: list<list<mixed>>}
     */
    private function paymentCsvPayload(array $report): array
    {
        $timezone = (string) config('app.timezone', 'Asia/Makassar');
        $headers = ['Kode Service', 'Pelanggan', 'Tanggal Pembayaran', 'Jenis', 'Metode', 'Nominal', 'Penerima'];
        $rows = [];

        /** @var Collection<int, Payment> $payments */
        $payments = $report['payments'];
        /** @var array<int, string> $receiverNames */
        $receiverNames = $report['paymentReceiverNames'];

        foreach ($payments as $payment) {
            $rows[] = [
                $payment->service?->service_code ?? '-',
                $payment->service?->customer?->name ?? '-',
                $payment->paid_at?->timezone($timezone)->format('Y-m-d H:i:s') ?? '',
                self::paymentTypeLabel($payment->payment_type),
                self::paymentMethodLabel($payment->payment_method),
                self::signedAmount($payment),
                $receiverNames[$payment->id] ?? '-',
            ];
        }

        return [$headers, $rows];
    }

    /**
     * @param  array<string, mixed>  $report
     * @return array{0: list<string>, 1: list<list<mixed>>}
     */
    private function reviewCsvPayload(array $report): array
    {
        $timezone = (string) config('app.timezone', 'Asia/Makassar');
        $headers = ['Kode Service', 'Pelanggan', 'Teknisi', 'Rating', 'Masalah Teratasi', 'Pelayanan Admin', 'Komentar', 'Tanggal Ulasan'];
        $rows = [];

        /** @var Collection<int, ServiceReview> $reviews */
        $reviews = $report['reviews'];

        foreach ($reviews as $review) {
            $resolutionBadge = ReviewMeta::resolutionBadge($review->resolution);
            $adminServiceBadge = ReviewMeta::adminServiceBadge($review->admin_service);

            $rows[] = [
                $review->service?->service_code ?? '-',
                $review->service?->customer?->name ?? '-',
                $review->technician?->name ?? '-',
                $review->rating,
                $resolutionBadge['label'] ?? '-',
                $adminServiceBadge['label'] ?? '-',
                $review->comment ?? '',
                $review->created_at?->timezone($timezone)->format('Y-m-d H:i:s') ?? '',
            ];
        }

        return [$headers, $rows];
    }
}
