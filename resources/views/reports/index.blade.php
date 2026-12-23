@extends('layouts.app')

@section('title', 'Laporan')

@php
    use App\Enums\PaymentType;
    use App\Services\ReportService;
    use App\Support\Format;
    use App\Support\ReviewMeta;

    $stats = $report['stats'];
    $reviewSummary = $report['reviewSummary'];
    $financialSummaries = $report['financialSummaries'];
    $paymentReceiverNames = $report['paymentReceiverNames'];

    $resolutionAnswered = array_sum($reviewSummary['resolution']);
    $adminServiceAnswered = array_sum($reviewSummary['adminService']);

    $exportLinks = [
        [
            'type' => ReportService::EXPORT_SERVICES,
            'label' => 'Data service',
            'note' => $report['services']->count().' baris',
        ],
        [
            'type' => ReportService::EXPORT_TECHNICIANS,
            'label' => 'Service per teknisi',
            'note' => count($report['technicianSummary']).' baris',
        ],
        [
            'type' => ReportService::EXPORT_PAYMENTS,
            'label' => 'Pembayaran jasa',
            'note' => $report['payments']->count().' baris',
        ],
        [
            'type' => ReportService::EXPORT_REVIEWS,
            'label' => 'Ulasan pelanggan',
            'note' => $report['reviews']->count().' baris',
        ],
    ];
@endphp

@section('content')
    <section class="page-stack report-page">
        <div class="page-heading">
            <div>
                <x-breadcrumbs :items="[
                    ['label' => 'Dashboard', 'href' => route('dashboard')],
                    ['label' => 'Laporan'],
                ]" />
                <p class="eyebrow">Manajemen</p>
                <h2>Laporan</h2>
            </div>

            <div class="report-heading-actions">
                <a
                    class="secondary-button icon-button"
                    href="{{ route('reports.print', $activeQuery) }}"
                    rel="noopener"
                    target="_blank"
                >
                    <x-icon name="Printer" :size="15" />
                    Cetak
                </a>

                <details
                    class="report-export"
                    x-data="reportExportMenu()"
                    @click.outside="close()"
                    @keydown.escape.window="close()"
                >
                    <summary class="secondary-button icon-button" aria-haspopup="menu">
                        <x-icon name="Download" :size="15" />
                        Ekspor CSV
                        <x-icon name="ChevronDown" :size="14" class="report-export-chevron" />
                    </summary>

                    <div class="report-export-menu" role="menu">
                        <div class="report-export-list" role="none">
                            @foreach ($exportLinks as $item)
                                <a
                                    href="{{ route('reports.export', array_merge(['type' => $item['type']], $activeQuery)) }}"
                                    role="menuitem"
                                    @click="close()"
                                >
                                    <span>{{ $item['label'] }}</span>
                                    <small>{{ $item['note'] }}</small>
                                </a>
                            @endforeach
                        </div>
                    </div>
                </details>
            </div>
        </div>

        <div class="panel">
            <form
                action="{{ route('reports.index') }}"
                class="filter-bar report-filter-bar"
                method="GET"
                x-data="reportFilterBar({
                    baseUrl: @js(route('reports.index')),
                    dateFrom: @js($filters['dateFrom']),
                    dateTo: @js($filters['dateTo']),
                    status: @js($filters['status']),
                    technicianId: @js($filters['technicianId']),
                })"
                @submit.prevent="submitNow()"
            >
                <div aria-label="Filter periode tanggal laporan" class="native-period-filter" role="group">
                    <label class="native-period-preset">
                        <select
                            aria-label="Pilih periode laporan"
                            x-model="periodMode"
                            @change="selectPeriod(periodMode)"
                        >
                            <option value="all">Periode</option>
                            <option value="today">Hari ini</option>
                            <option value="yesterday">Kemarin</option>
                            <option value="last7">7 hari terakhir</option>
                            <option value="last30">30 hari terakhir</option>
                            <option value="thisMonth">Bulan ini</option>
                            <option value="custom">Pilih tanggal sendiri…</option>
                        </select>
                    </label>

                    <div class="native-date-range" x-show="periodMode === 'custom'">
                        <label class="native-date-field">
                            <span>Dari</span>
                            <input
                                aria-label="Tanggal mulai"
                                name="dateFrom"
                                type="date"
                                value="{{ $filters['dateFrom'] }}"
                                :max="dateTo || null"
                                x-model="dateFrom"
                                @change="applyNow()"
                            >
                        </label>
                        <label class="native-date-field">
                            <span>Sampai</span>
                            <input
                                aria-label="Tanggal akhir"
                                name="dateTo"
                                type="date"
                                value="{{ $filters['dateTo'] }}"
                                :min="dateFrom || null"
                                x-model="dateTo"
                                @change="applyNow()"
                            >
                        </label>
                        <button
                            aria-label="Reset periode tanggal"
                            class="native-date-reset"
                            title="Reset periode"
                            type="button"
                            :disabled="!dateFrom && !dateTo"
                            @disabled($filters['dateFrom'] === '' && $filters['dateTo'] === '')
                            @click="resetPeriod()"
                        >
                            <x-icon name="X" :size="14" />
                        </button>
                    </div>
                </div>

                <select
                    aria-label="Filter status laporan"
                    name="status"
                    x-model="status"
                    @change="applyNow()"
                >
                    @foreach ($statusOptions as $value => $label)
                        <option value="{{ $value }}" @selected($filters['status'] === $value)>{{ $label }}</option>
                    @endforeach
                </select>

                <select
                    aria-label="Filter teknisi laporan"
                    name="technicianId"
                    x-model="technicianId"
                    @change="applyNow()"
                >
                    <option value="">Semua Teknisi</option>
                    @foreach ($technicians as $technician)
                        <option
                            value="{{ $technician->id }}"
                            @selected($filters['technicianId'] === (string) $technician->id)
                        >{{ $technician->name }}</option>
                    @endforeach
                </select>

                <div class="filter-actions">
                    @if ($hasActiveFilters)
                        <a
                            class="secondary-button filter-reset-button"
                            href="{{ route('reports.index') }}"
                        >Reset</a>
                    @else
                        <button
                            class="secondary-button filter-reset-button"
                            disabled
                            type="button"
                        >Reset</button>
                    @endif

                    <noscript>
                        <button class="primary-button" type="submit">Terapkan</button>
                    </noscript>
                </div>
            </form>

            @if ($errors->any())
                <p class="error-text report-filter-error" role="alert">{{ $errors->first() }}</p>
            @endif

            <p class="report-filter-summary" aria-live="polite">
                Menampilkan: {{ implode(' · ', $filterSummary) }}
            </p>
        </div>

        <div class="report-kpis">
            <div class="dashboard-highlight-card tone-neutral">
                <span aria-hidden="true" class="dashboard-highlight-icon">
                    <x-icon name="ClipboardList" :size="18" />
                </span>
                <div>
                    <span class="dashboard-highlight-label">Total Tiket</span>
                    <strong>{{ $stats['total'] }}</strong>
                    <small>{{ $stats['inProgress'] }} masih dalam proses</small>
                </div>
            </div>

            <div class="dashboard-highlight-card tone-green">
                <span aria-hidden="true" class="dashboard-highlight-icon">
                    <x-icon name="CheckCircle2" :size="18" />
                </span>
                <div>
                    <span class="dashboard-highlight-label">Tiket Selesai</span>
                    <strong>{{ $stats['finished'] }}</strong>
                    <small>{{ $stats['finishedPercent'] }}% dari total · {{ $stats['pickedUp'] }} sudah diambil</small>
                </div>
            </div>

            <div class="dashboard-highlight-card tone-blue">
                <span aria-hidden="true" class="dashboard-highlight-icon">
                    <x-icon name="Wallet" :size="18" />
                </span>
                <div>
                    <span class="dashboard-highlight-label">Pendapatan Jasa</span>
                    <strong>{{ Format::rupiah($report['income']) }}</strong>
                    <small>{{ $report['payments']->count() }} transaksi pembayaran</small>
                </div>
            </div>

            <div class="dashboard-highlight-card tone-amber">
                <span aria-hidden="true" class="dashboard-highlight-icon">
                    <x-icon name="Star" :size="18" />
                </span>
                <div>
                    <span class="dashboard-highlight-label">Rating Pelanggan</span>
                    <strong>{{ $reviewSummary['total'] > 0 ? number_format($reviewSummary['average'], 1, '.', '') . ' / 5' : '-' }}</strong>
                    <small>{{ $reviewSummary['total'] }} ulasan dari {{ $reviewSummary['eligible'] }} tiket diambil</small>
                </div>
            </div>
        </div>

        <section class="panel report-panel" aria-labelledby="report-services-heading">
            <div class="section-title report-section-title">
                <div>
                    <h3 id="report-services-heading">Laporan Service</h3>
                    <p class="muted">Klik baris untuk membuka Detail Tiket.</p>
                </div>
                <span class="report-section-meta">{{ $stats['finished'] }} selesai · {{ $stats['inProgress'] }} masih proses</span>
            </div>

            @if ($report['statusCounts'] !== [])
                <div class="report-status-summary" aria-label="Ringkasan jumlah per status">
                    @foreach ($report['statusCounts'] as $statusItem)
                        <span class="report-status-chip">
                            <x-status-badge :status="$statusItem['status']" />
                            <strong>{{ $statusItem['total'] }}</strong>
                        </span>
                    @endforeach
                </div>
            @endif

            <x-data-table
                :columns="['Kode Service', 'Tanggal Masuk', 'Pelanggan', 'Perangkat', 'Teknisi', 'Status', 'Pembayaran']"
                :empty="$servicesPaginator->isEmpty()"
                x-data="clickableTable()"
            >
                @foreach ($servicesPaginator as $service)
                    @php
                        $detailUrl = route('services.show', [
                            'service' => $service,
                            'back' => $currentReportUrl,
                        ]);
                        $summary = $financialSummaries[$service->id];
                    @endphp
                    <tr
                        class="is-row-link"
                        data-href="{{ $detailUrl }}"
                        @click="openRow($event, $el.dataset.href)"
                    >
                        <td>
                            <a class="row-code-link report-code" href="{{ $detailUrl }}">{{ $service->service_code }}</a>
                        </td>
                        <td>{{ Format::dateText($service->received_at) }}</td>
                        <td>{{ $service->customer?->name ?? '-' }}</td>
                        <td>{{ ReportService::deviceText($service) }}</td>
                        <td>{{ $service->technician?->name ?? '-' }}</td>
                        <td><x-status-badge :status="$service->status" /></td>
                        <td><x-status-badge :status="$summary->paymentStatus" /></td>
                    </tr>
                @endforeach
            </x-data-table>

            @if ($servicesPaginator->hasPages())
                {{ $servicesPaginator->links() }}
            @endif
        </section>

        <section class="panel report-panel" aria-labelledby="report-technicians-heading">
            <div class="section-title report-section-title">
                <div>
                    <h3 id="report-technicians-heading">Service per Teknisi</h3>
                    <p class="muted">Selesai = Selesai, Menunggu Diambil, dan Diambil.</p>
                </div>
            </div>

            <x-data-table
                :columns="['Teknisi', 'Jumlah Service', 'Selesai', 'Masih Proses', 'Penyelesaian']"
                :empty="$report['technicianSummary'] === []"
            >
                @foreach ($report['technicianSummary'] as $row)
                    <tr>
                        <td><strong>{{ $row['technician_name'] }}</strong></td>
                        <td>{{ $row['total_service'] }}</td>
                        <td>{{ $row['selesai'] }}</td>
                        <td>{{ $row['masih_proses'] }}</td>
                        <td>
                            <span class="report-inline-bar">
                                <span aria-hidden="true"><span style="width: {{ $row['percent'] }}%"></span></span>
                                {{ $row['total_service'] > 0 ? $row['percent'].'%' : '-' }}
                            </span>
                        </td>
                    </tr>
                @endforeach
            </x-data-table>
        </section>

        <section class="panel report-panel" aria-labelledby="report-payments-heading">
            <div class="section-title report-section-title">
                <div>
                    <h3 id="report-payments-heading">Pembayaran / Pendapatan Jasa</h3>
                    <p class="muted">Mengikuti filter periode berdasarkan tanggal pembayaran. Refund mengurangi total.</p>
                </div>
                <span class="report-section-total">Total {{ Format::rupiah($report['income']) }}</span>
            </div>

            <x-data-table
                :columns="['Kode Service', 'Pelanggan', 'Tanggal Pembayaran', 'Jenis', 'Metode', 'Nominal', 'Penerima']"
                :empty="$paymentsPaginator->isEmpty()"
            >
                @foreach ($paymentsPaginator as $payment)
                    @php
                        $isRefund = $payment->payment_type === PaymentType::REFUND;
                        $signedAmount = ReportService::signedAmount($payment);
                    @endphp
                    <tr>
                        <td><strong class="report-code">{{ $payment->service?->service_code ?? '-' }}</strong></td>
                        <td>{{ $payment->service?->customer?->name ?? '-' }}</td>
                        <td>{{ Format::dateText($payment->paid_at) }}</td>
                        <td>{{ ReportService::paymentTypeLabel($payment->payment_type) }}</td>
                        <td>{{ ReportService::paymentMethodLabel($payment->payment_method) }}</td>
                        <td>
                            <span class="report-amount{{ $isRefund ? ' is-refund' : '' }}">
                                {{ Format::rupiah($signedAmount) }}
                            </span>
                        </td>
                        <td>{{ $paymentReceiverNames[$payment->id] ?? '-' }}</td>
                    </tr>
                @endforeach
            </x-data-table>

            @if ($paymentsPaginator->hasPages())
                {{ $paymentsPaginator->links() }}
            @endif
        </section>

        <section class="panel report-panel" aria-labelledby="report-reviews-heading">
            <div class="section-title report-section-title">
                <div>
                    <h3 id="report-reviews-heading">Rekap Ulasan Pelanggan</h3>
                    <p class="muted">Ulasan dari tiket yang cocok dengan filter laporan.</p>
                </div>
            </div>

            <div class="report-review-overview">
                <div class="report-review-score">
                    <strong>{{ $reviewSummary['total'] > 0 ? number_format($reviewSummary['average'], 1, '.', '') : '-' }}</strong>
                    <x-star-rating :rating="(int) round($reviewSummary['average'])" :size="16" />
                    <small>{{ $reviewSummary['total'] }} ulasan dari {{ $reviewSummary['eligible'] }} tiket diambil</small>
                </div>

                <div class="report-review-block">
                    <span class="report-review-block-title">Sebaran bintang</span>
                    @foreach ($reviewSummary['distribution'] as $row)
                        @php
                            $percent = $reviewSummary['total'] > 0
                                ? (int) round(($row['total'] / $reviewSummary['total']) * 100)
                                : 0;
                        @endphp
                        <div class="report-bar-row">
                            <span class="report-bar-label">{{ $row['rating'] }}★</span>
                            <span class="report-bar-track" aria-hidden="true"><span style="width: {{ $percent }}%"></span></span>
                            <span class="report-bar-value"><strong>{{ $row['total'] }}</strong> <small>{{ $percent }}%</small></span>
                        </div>
                    @endforeach
                </div>

                <div class="report-review-block">
                    <span class="report-review-block-title">Masalah perangkat teratasi</span>
                    @foreach (ReviewMeta::RESOLUTION_OPTIONS as $option)
                        @php
                            $count = $reviewSummary['resolution'][$option['value']] ?? 0;
                            $percent = $resolutionAnswered > 0
                                ? (int) round(($count / $resolutionAnswered) * 100)
                                : 0;
                        @endphp
                        <div class="report-bar-row">
                            <span class="report-bar-label">
                                <span class="choice-badge tone-{{ $option['tone'] }}">{{ $option['shortLabel'] }}</span>
                            </span>
                            <span class="report-bar-track" aria-hidden="true"><span style="width: {{ $percent }}%"></span></span>
                            <span class="report-bar-value"><strong>{{ $count }}</strong> <small>{{ $percent }}%</small></span>
                        </div>
                    @endforeach
                </div>

                <div class="report-review-block">
                    <span class="report-review-block-title">Pelayanan admin</span>
                    @foreach (ReviewMeta::ADMIN_SERVICE_OPTIONS as $option)
                        @php
                            $count = $reviewSummary['adminService'][$option['value']] ?? 0;
                            $percent = $adminServiceAnswered > 0
                                ? (int) round(($count / $adminServiceAnswered) * 100)
                                : 0;
                        @endphp
                        <div class="report-bar-row">
                            <span class="report-bar-label">
                                <span class="choice-badge tone-{{ $option['tone'] }}">{{ $option['shortLabel'] }}</span>
                            </span>
                            <span class="report-bar-track" aria-hidden="true"><span style="width: {{ $percent }}%"></span></span>
                            <span class="report-bar-value"><strong>{{ $count }}</strong> <small>{{ $percent }}%</small></span>
                        </div>
                    @endforeach
                </div>
            </div>

            <x-data-table
                :columns="['Kode Service', 'Pelanggan', 'Teknisi', 'Rating', 'Masalah', 'Admin', 'Komentar', 'Tanggal']"
                :empty="$reviewsPaginator->isEmpty()"
            >
                @foreach ($reviewsPaginator as $review)
                    @php
                        $resolutionBadge = ReviewMeta::resolutionBadge($review->resolution);
                        $adminBadge = ReviewMeta::adminServiceBadge($review->admin_service);
                    @endphp
                    <tr>
                        <td><strong class="report-code">{{ $review->service?->service_code ?? '-' }}</strong></td>
                        <td>{{ $review->service?->customer?->name ?? '-' }}</td>
                        <td>{{ $review->technician?->name ?? '-' }}</td>
                        <td><x-star-rating :rating="$review->rating" :size="13" /></td>
                        <td>
                            @if ($resolutionBadge !== null)
                                <span class="choice-badge tone-{{ $resolutionBadge['tone'] }}">{{ $resolutionBadge['label'] }}</span>
                            @else
                                -
                            @endif
                        </td>
                        <td>
                            @if ($adminBadge !== null)
                                <span class="choice-badge tone-{{ $adminBadge['tone'] }}">{{ $adminBadge['label'] }}</span>
                            @else
                                -
                            @endif
                        </td>
                        <td><span class="report-comment">{{ $review->comment ?: '-' }}</span></td>
                        <td>{{ Format::dateText($review->created_at) }}</td>
                    </tr>
                @endforeach
            </x-data-table>

            @if ($reviewsPaginator->hasPages())
                {{ $reviewsPaginator->links() }}
            @endif
        </section>
    </section>
@endsection
