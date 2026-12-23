<?php

namespace App\Http\Controllers;

use App\Http\Requests\Reports\ReportFilterRequest;
use App\Services\ReportService;
use App\Support\StatusLabel;
use Illuminate\Http\Response;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\View\View;

class ReportController extends Controller
{
    public const int SERVICES_PER_PAGE = 20;

    public const int PAYMENTS_PER_PAGE = 20;

    public const int REVIEWS_PER_PAGE = 20;

    public function __construct(
        private readonly ReportService $reportService,
    ) {}

    public function index(ReportFilterRequest $request): View
    {
        $filters = $request->filters();
        $report = $this->reportService->summary($filters);
        $technicians = $this->reportService->technicians();

        $activeQuery = $this->activeQuery($filters);
        $hasActiveFilters = $activeQuery !== [];

        $technicianName = null;
        if ($filters['technicianId'] !== null) {
            $technicianName = $technicians
                ->firstWhere('id', $filters['technicianId'])
                ?->name ?? '#'.$filters['technicianId'];
        }

        $filterSummary = [
            ReportService::periodLabel($filters['dateFrom'], $filters['dateTo']),
            $filters['status'] !== null ? 'Status: '.StatusLabel::text($filters['status']) : 'Semua status',
            $technicianName !== null ? 'Teknisi: '.$technicianName : 'Semua teknisi',
        ];

        $currentReportUrl = '/reports'.($request->getQueryString() ? '?'.$request->getQueryString() : '');

        $servicesPaginator = $this->paginateCollection(
            $report['services'],
            self::SERVICES_PER_PAGE,
            'page',
            $request,
        );

        $paymentsPaginator = $this->paginateCollection(
            $report['payments'],
            self::PAYMENTS_PER_PAGE,
            'payments_page',
            $request,
        );

        $reviewsPaginator = $this->paginateCollection(
            $report['reviews'],
            self::REVIEWS_PER_PAGE,
            'reviews_page',
            $request,
        );

        return view('reports.index', [
            'report' => $report,
            'filters' => [
                'dateFrom' => $filters['dateFrom'] ?? '',
                'dateTo' => $filters['dateTo'] ?? '',
                'status' => $filters['status'] ?? '',
                'technicianId' => $filters['technicianId'] !== null ? (string) $filters['technicianId'] : '',
            ],
            'activeQuery' => $activeQuery,
            'hasActiveFilters' => $hasActiveFilters,
            'filterSummary' => $filterSummary,
            'statusOptions' => ReportService::STATUS_OPTIONS,
            'technicians' => $technicians,
            'servicesPaginator' => $servicesPaginator,
            'paymentsPaginator' => $paymentsPaginator,
            'reviewsPaginator' => $reviewsPaginator,
            'currentReportUrl' => $currentReportUrl,
        ]);
    }

    public function export(ReportFilterRequest $request, string $type): Response
    {
        $payload = $this->reportService->buildCsv($type, $request->filters());

        return response($payload['content'], 200, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="'.$payload['filename'].'"',
            'Cache-Control' => 'no-store, private',
        ]);
    }

    public function print(ReportFilterRequest $request): View
    {
        $filters = $request->filters();
        $report = $this->reportService->summary($filters);
        $technicians = $this->reportService->technicians();

        $activeQuery = $this->activeQuery($filters);
        $technicianName = null;
        if ($filters['technicianId'] !== null) {
            $technicianName = $technicians
                ->firstWhere('id', $filters['technicianId'])
                ?->name ?? '#'.$filters['technicianId'];
        }

        $filterNotes = [];
        if ($filters['status'] !== null) {
            $filterNotes[] = 'Status: '.StatusLabel::text($filters['status']);
        }
        if ($technicianName !== null) {
            $filterNotes[] = 'Teknisi: '.$technicianName;
        }

        return view('reports.print', [
            'report' => $report,
            'business' => $report['business'],
            'periodLabel' => ReportService::periodLabel($filters['dateFrom'], $filters['dateTo']),
            'filterNotes' => $filterNotes,
            'activeQuery' => $activeQuery,
            'currentUser' => $request->user(),
        ]);
    }

    /**
     * @param  array{dateFrom: ?string, dateTo: ?string, status: ?string, technicianId: ?int}  $filters
     * @return array<string, string>
     */
    private function activeQuery(array $filters): array
    {
        $query = [];
        if ($filters['dateFrom'] !== null) {
            $query['dateFrom'] = $filters['dateFrom'];
        }
        if ($filters['dateTo'] !== null) {
            $query['dateTo'] = $filters['dateTo'];
        }
        if ($filters['status'] !== null) {
            $query['status'] = $filters['status'];
        }
        if ($filters['technicianId'] !== null) {
            $query['technicianId'] = (string) $filters['technicianId'];
        }

        return $query;
    }

    /**
     * @template TItem
     *
     * @param  Collection<int, TItem>  $items
     * @return LengthAwarePaginator<int, TItem>
     */
    private function paginateCollection(
        Collection $items,
        int $perPage,
        string $pageName,
        ReportFilterRequest $request,
    ): LengthAwarePaginator {
        $total = $items->count();
        $lastPage = max(1, (int) ceil($total / $perPage));
        $page = max(1, min((int) $request->query($pageName, 1), $lastPage));
        $slice = $items->slice(($page - 1) * $perPage, $perPage)->values();

        return (new LengthAwarePaginator(
            $slice,
            $total,
            $perPage,
            $page,
            [
                'path' => $request->url(),
                'pageName' => $pageName,
            ],
        ))->withQueryString();
    }
}
