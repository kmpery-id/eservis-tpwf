<?php

namespace App\Services;

use App\Enums\ApprovalStatus;
use App\Enums\ItemType;
use App\Enums\Role;
use App\Models\Service;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

class ServiceListQuery
{
    public const int PER_PAGE = 10;

    public const int MAX_STATUS_FILTERS = 12;

    /**
     * Opsi status persis `ServicesPage.tsx`, dengan label `MENUNGGU_SPAREPART` = "Menunggu Komponen".
     *
     * @var array<string, string>
     */
    public const array STATUS_OPTIONS = [
        '' => 'Semua Status',
        'MENUNGGU_REVIEW_ADMIN,SELESAI,MENUNGGU_DIAMBIL' => 'Perlu Tindakan Admin',
        'MASUK' => 'Perlu Diperiksa',
        'DICEK' => 'Sedang Diperiksa',
        'MENUNGGU_REVIEW_ADMIN' => 'Menunggu Review Admin',
        'MENUNGGU_PERSETUJUAN' => 'Menunggu Persetujuan',
        'PROSES' => 'Dalam Proses',
        'MENUNGGU_SPAREPART' => 'Menunggu Komponen',
        'SELESAI' => 'Selesai',
        'MENUNGGU_DIAMBIL' => 'Menunggu Diambil',
        'DIAMBIL' => 'Diambil',
        'DITOLAK_PELANGGAN' => 'Ditolak Pelanggan',
        'DIBATALKAN' => 'Dibatalkan',
        'CLAIM_GARANSI' => 'Claim Garansi',
    ];

    /**
     * @var array<string, string>
     */
    public const array PAYMENT_STATUS_OPTIONS = [
        '' => 'Semua Pembayaran',
        FinancialSummary::STATUS_BELUM_BAYAR => 'Belum Bayar',
        FinancialSummary::STATUS_SEBAGIAN => 'Sebagian',
        FinancialSummary::STATUS_LUNAS => 'Lunas',
        FinancialSummary::STATUS_TANPA_BIAYA => 'Tanpa Biaya',
    ];

    /**
     * Normalisasi dan sanitasi parameter filter GET.
     *
     * @param  array<string, mixed>  $input
     * @return array{
     *     q: string,
     *     status: string,
     *     statuses: list<string>,
     *     paymentStatus: string,
     *     technicianId: string,
     *     dateFrom: string,
     *     dateTo: string,
     *     owner: string,
     *     hasActiveFilters: bool
     * }
     */
    public function parseFilters(User $user, array $input): array
    {
        $q = is_scalar($input['q'] ?? null) ? trim((string) $input['q']) : '';

        $rawStatus = is_scalar($input['status'] ?? null) ? trim((string) $input['status']) : '';
        $validStatuses = ServiceStatusService::validValues();
        $statuses = [];
        if ($rawStatus !== '') {
            $parts = array_slice(
                array_values(array_filter(
                    array_map('trim', explode(',', $rawStatus)),
                    static fn (string $value): bool => $value !== '',
                )),
                0,
                self::MAX_STATUS_FILTERS,
            );

            $statuses = array_values(array_unique(array_filter(
                $parts,
                static fn (string $value): bool => in_array($value, $validStatuses, true),
            )));
        }

        $statusValue = $statuses !== [] ? implode(',', $statuses) : '';

        $rawPaymentStatus = is_scalar($input['paymentStatus'] ?? null)
            ? trim((string) $input['paymentStatus'])
            : '';
        $paymentStatus = ($user->isOffice() && in_array($rawPaymentStatus, FinancialSummary::PAYMENT_STATUSES, true))
            ? $rawPaymentStatus
            : '';

        $rawTechId = $input['technicianId'] ?? null;
        $technicianId = (is_scalar($rawTechId) && ctype_digit(trim((string) $rawTechId)) && (int) $rawTechId > 0)
            ? (string) (int) $rawTechId
            : '';

        $dateFrom = $this->sanitizeDate($input['dateFrom'] ?? null);
        $dateTo = $this->sanitizeDate($input['dateTo'] ?? null);

        $rawOwner = is_scalar($input['owner'] ?? null) ? trim((string) $input['owner']) : '';
        $owner = ($user->role === Role::ADMIN_SERVICE && $rawOwner === 'me') ? 'me' : '';

        $hasActiveFilters = $q !== ''
            || $statusValue !== ''
            || $paymentStatus !== ''
            || $technicianId !== ''
            || $dateFrom !== ''
            || $dateTo !== ''
            || $owner !== '';

        return [
            'q' => $q,
            'status' => $statusValue,
            'statuses' => $statuses,
            'paymentStatus' => $paymentStatus,
            'technicianId' => $technicianId,
            'dateFrom' => $dateFrom,
            'dateTo' => $dateTo,
            'owner' => $owner,
            'hasActiveFilters' => $hasActiveFilters,
        ];
    }

    /**
     * @param  array<string, mixed>  $input
     * @return LengthAwarePaginator<int, Service>
     */
    public function paginate(User $user, array $input): LengthAwarePaginator
    {
        $filters = $this->parseFilters($user, $input);

        return $this->buildQuery($user, $filters)
            ->paginate(self::PER_PAGE)
            ->withQueryString();
    }

    /**
     * @param  array{
     *     q: string,
     *     status: string,
     *     statuses: list<string>,
     *     paymentStatus: string,
     *     technicianId: string,
     *     dateFrom: string,
     *     dateTo: string,
     *     owner: string,
     *     hasActiveFilters: bool
     * }  $filters
     * @return Builder<Service>
     */
    private function buildQuery(User $user, array $filters): Builder
    {
        $isOffice = $user->isOffice();

        $query = Service::query()
            ->with(['customer', 'device', 'technician'])
            ->join('customers', 'customers.id', '=', 'services.customer_id')
            ->join('devices', 'devices.id', '=', 'services.device_id');

        if ($isOffice) {
            $itemAggregates = DB::table('service_items')
                ->selectRaw('service_id, COUNT(*) AS approved_service_count, COALESCE(SUM(subtotal), 0) AS approved_service_cost')
                ->where('item_type', ItemType::SERVICE->value)
                ->where('approval_status', ApprovalStatus::APPROVED->value)
                ->groupBy('service_id');

            $paymentAggregates = DB::table('payments')
                ->selectRaw("service_id, COALESCE(SUM(CASE WHEN payment_type = 'REFUND' THEN -amount ELSE amount END), 0) AS paid_amount")
                ->groupBy('service_id');

            $query
                ->leftJoinSub($itemAggregates, 'fin_items', 'fin_items.service_id', '=', 'services.id')
                ->leftJoinSub($paymentAggregates, 'fin_payments', 'fin_payments.service_id', '=', 'services.id')
                ->select([
                    'services.*',
                    DB::raw('COALESCE(fin_items.approved_service_count, 0) AS approved_service_count'),
                    DB::raw('COALESCE(fin_items.approved_service_cost, 0) AS approved_service_cost'),
                    DB::raw('COALESCE(fin_payments.paid_amount, 0) AS paid_amount'),
                ]);
        } else {
            $query->select('services.*');
        }

        if ($filters['owner'] === 'me' && $user->role === Role::ADMIN_SERVICE) {
            $query->where('services.created_by', $user->id);
        }

        if ($filters['statuses'] !== []) {
            $query->whereIn('services.status', $filters['statuses']);
        }

        if ($filters['technicianId'] !== '') {
            $query->where('services.technician_id', (int) $filters['technicianId']);
        }

        if ($filters['dateFrom'] !== '') {
            $from = Carbon::createFromFormat('!Y-m-d', $filters['dateFrom'], config('app.timezone'))->startOfDay();
            $query->where('services.received_at', '>=', $from);
        }

        if ($filters['dateTo'] !== '') {
            $to = Carbon::createFromFormat('!Y-m-d', $filters['dateTo'], config('app.timezone'))->endOfDay();
            $query->where('services.received_at', '<=', $to);
        }

        if ($filters['q'] !== '') {
            $like = '%'.$filters['q'].'%';
            $query->where(function (Builder $builder) use ($like): void {
                $builder
                    ->where('services.service_code', 'like', $like)
                    ->orWhere('customers.name', 'like', $like)
                    ->orWhere('devices.brand', 'like', $like)
                    ->orWhere('devices.model', 'like', $like);
            });
        }

        if ($isOffice && $filters['paymentStatus'] !== '') {
            $this->applyPaymentStatusFilter($query, $filters['paymentStatus']);
        }

        return $query
            ->orderByDesc('services.received_at')
            ->orderByDesc('services.id');
    }

    /**
     * Filter status pembayaran konsisten dengan rumus `FinancialSummary::calculate`.
     *
     * @param  Builder<Service>  $query
     */
    private function applyPaymentStatusFilter(Builder $query, string $paymentStatus): void
    {
        $serviceCostExpr = 'CASE WHEN COALESCE(fin_items.approved_service_count, 0) > 0 THEN COALESCE(fin_items.approved_service_cost, 0) ELSE COALESCE(services.estimated_cost, 0) END';
        $paidExpr = 'COALESCE(fin_payments.paid_amount, 0)';
        $claimType = Service::TYPE_WARRANTY_CLAIM;

        match ($paymentStatus) {
            FinancialSummary::STATUS_TANPA_BIAYA => $query->whereRaw(
                "({$serviceCostExpr}) <= 0 AND services.service_type = ?",
                [$claimType],
            ),
            FinancialSummary::STATUS_BELUM_BAYAR => $query->whereRaw(
                "(({$serviceCostExpr}) <= 0 AND services.service_type <> ?) OR (({$serviceCostExpr}) > 0 AND ({$paidExpr}) <= 0)",
                [$claimType],
            ),
            FinancialSummary::STATUS_SEBAGIAN => $query->whereRaw(
                "({$serviceCostExpr}) > 0 AND ({$paidExpr}) > 0 AND ({$paidExpr}) < ({$serviceCostExpr})",
            ),
            FinancialSummary::STATUS_LUNAS => $query->whereRaw(
                "({$serviceCostExpr}) > 0 AND ({$paidExpr}) >= ({$serviceCostExpr})",
            ),
            default => null,
        };
    }

    private function sanitizeDate(mixed $value): string
    {
        if (! is_scalar($value)) {
            return '';
        }

        $trimmed = trim((string) $value);
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $trimmed) !== 1) {
            return '';
        }

        $parsed = Carbon::createFromFormat('!Y-m-d', $trimmed);
        if ($parsed === false || $parsed->format('Y-m-d') !== $trimmed) {
            return '';
        }

        return $trimmed;
    }
}
