@extends('layouts.print')

@section('title', 'Cetak Laporan')

@php
    use App\Enums\PaymentType;
    use App\Services\ReportService;
    use App\Support\ActorLabel;
    use App\Support\Format;
    use App\Support\ReviewMeta;
    use App\Support\StatusLabel;

    $stats = $report['stats'];
    $reviewSummary = $report['reviewSummary'];
    $financialSummaries = $report['financialSummaries'];
    $paymentReceiverNames = $report['paymentReceiverNames'];

    $contact = implode(' · ', array_filter([
        $business['phone'] ?? null,
        $business['email'] ?? null,
        $business['website'] ?? null,
    ], static fn (?string $item): bool => $item !== null && trim($item) !== '' && trim($item) !== '-'));
@endphp

@section('toolbar')
    <div class="report-print-toolbar-inner">
        <a class="secondary-button icon-button" href="{{ route('reports.index', $activeQuery) }}">
            <x-icon name="ArrowLeft" :size="15" />
            Kembali ke Laporan
        </a>
        <div class="report-print-toolbar-actions">
            <span class="muted">Cetak A4 portrait (Ctrl+P / Cmd+P bila dialog tidak muncul otomatis).</span>
            <button class="primary-button icon-button" onclick="window.print()" type="button">
                <x-icon name="Printer" :size="15" />
                Cetak Sekarang
            </button>
        </div>
    </div>
@endsection

@section('content')
    <div class="report-print-doc">
        <header class="report-print-header">
            <img alt="Logo {{ $business['name'] ?? config('business.name') }}" class="report-print-logo" src="{{ asset('images/brand-mark.svg') }}">
            <div>
                <h1>{{ $business['name'] ?? config('business.name') }}</h1>
                @if (! empty($business['address']))
                    <p>{{ $business['address'] }}</p>
                @endif
                @if ($contact !== '')
                    <p>{{ $contact }}</p>
                @endif
            </div>
            <div class="report-print-meta">
                <strong>Laporan Ringkasan Servis</strong>
                <span>Periode: {{ $periodLabel }}</span>
                @if ($filterNotes !== [])
                    <span>{{ implode(' · ', $filterNotes) }}</span>
                @endif
                <small>Dicetak {{ Format::dateText($report['generatedAt']) }}</small>
            </div>
        </header>

        <section>
            <div class="report-print-kpis">
                <div>
                    <span>Total Tiket</span>
                    <strong>{{ $stats['total'] }}</strong>
                    <small>{{ $stats['inProgress'] }} masih dalam proses</small>
                </div>
                <div>
                    <span>Tiket Selesai</span>
                    <strong>{{ $stats['finished'] }}</strong>
                    <small>{{ $stats['finishedPercent'] }}% · {{ $stats['pickedUp'] }} diambil</small>
                </div>
                <div>
                    <span>Pendapatan Jasa</span>
                    <strong>{{ Format::rupiah($report['income']) }}</strong>
                    <small>{{ $report['payments']->count() }} transaksi pembayaran</small>
                </div>
                <div>
                    <span>Rating Pelanggan</span>
                    <strong>{{ $reviewSummary['total'] > 0 ? number_format($reviewSummary['average'], 1, '.', '') . ' / 5' : '-' }}</strong>
                    <small>{{ $reviewSummary['total'] }} ulasan dari {{ $reviewSummary['eligible'] }} diambil</small>
                </div>
            </div>
        </section>

        <section>
            <h2>
                <span>1. Laporan Service</span>
                <small>{{ $stats['total'] }} tiket · {{ $stats['finished'] }} selesai · {{ $stats['inProgress'] }} masih proses</small>
            </h2>

            @if ($report['statusCounts'] !== [])
                <p class="report-print-note">
                    Ringkasan status:
                    {{ implode(' · ', array_map(static fn (array $item): string => $item['label'].' ('.$item['total'].')', $report['statusCounts'])) }}
                </p>
            @endif

            <table class="report-print-table">
                <thead>
                    <tr>
                        <th>Kode Service</th>
                        <th>Tanggal Masuk</th>
                        <th>Pelanggan</th>
                        <th>Perangkat</th>
                        <th>Teknisi</th>
                        <th>Status</th>
                        <th>Pembayaran</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($report['services'] as $service)
                        @php
                            $summary = $financialSummaries[$service->id];
                        @endphp
                        <tr>
                            <td><strong>{{ $service->service_code }}</strong></td>
                            <td>{{ Format::dateText($service->received_at) }}</td>
                            <td>{{ $service->customer?->name ?? '-' }}</td>
                            <td>{{ ReportService::deviceText($service) }}</td>
                            <td>{{ $service->technician?->name ?? '-' }}</td>
                            <td>{{ StatusLabel::text($service->status) }}</td>
                            <td>{{ StatusLabel::text($summary->paymentStatus) }}</td>
                        </tr>
                    @empty
                        <tr>
                            <td class="is-empty" colspan="7">Tidak ada data service pada periode ini.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </section>

        <section>
            <h2>
                <span>2. Service per Teknisi</span>
                <small>{{ count($report['technicianSummary']) }} teknisi</small>
            </h2>

            <table class="report-print-table">
                <thead>
                    <tr>
                        <th>Teknisi</th>
                        <th class="is-num">Jumlah Service</th>
                        <th class="is-num">Selesai</th>
                        <th class="is-num">Masih Proses</th>
                        <th class="is-num">Penyelesaian</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($report['technicianSummary'] as $row)
                        <tr>
                            <td>{{ $row['technician_name'] }}</td>
                            <td class="is-num">{{ $row['total_service'] }}</td>
                            <td class="is-num">{{ $row['selesai'] }}</td>
                            <td class="is-num">{{ $row['masih_proses'] }}</td>
                            <td class="is-num">{{ $row['total_service'] > 0 ? $row['percent'].'%' : '-' }}</td>
                        </tr>
                    @empty
                        <tr>
                            <td class="is-empty" colspan="5">Tidak ada data teknisi.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </section>

        <section>
            <h2>
                <span>3. Pembayaran / Pendapatan Jasa</span>
                <small>Total {{ Format::rupiah($report['income']) }}</small>
            </h2>

            <table class="report-print-table">
                <thead>
                    <tr>
                        <th>Kode Service</th>
                        <th>Pelanggan</th>
                        <th>Tanggal Pembayaran</th>
                        <th>Jenis</th>
                        <th>Metode</th>
                        <th class="is-num">Nominal</th>
                        <th>Penerima</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($report['payments'] as $payment)
                        @php
                            $isRefund = $payment->payment_type === PaymentType::REFUND;
                            $signedAmount = ReportService::signedAmount($payment);
                        @endphp
                        <tr>
                            <td><strong>{{ $payment->service?->service_code ?? '-' }}</strong></td>
                            <td>{{ $payment->service?->customer?->name ?? '-' }}</td>
                            <td>{{ Format::dateText($payment->paid_at) }}</td>
                            <td>{{ ReportService::paymentTypeLabel($payment->payment_type) }}</td>
                            <td>{{ ReportService::paymentMethodLabel($payment->payment_method) }}</td>
                            <td class="is-num{{ $isRefund ? ' report-amount is-refund' : '' }}">{{ Format::rupiah($signedAmount) }}</td>
                            <td>{{ $paymentReceiverNames[$payment->id] ?? '-' }}</td>
                        </tr>
                    @empty
                        <tr>
                            <td class="is-empty" colspan="7">Tidak ada data pembayaran pada periode ini.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </section>

        <section>
            <h2>
                <span>4. Rekap Ulasan Pelanggan</span>
                <small>{{ $reviewSummary['total'] }} ulasan</small>
            </h2>

            <div class="report-print-review-summary">
                <p>
                    <strong>Rata-rata rating:</strong>
                    {{ $reviewSummary['total'] > 0 ? number_format($reviewSummary['average'], 1, '.', '') . ' / 5' : '-' }}
                    ({{ $reviewSummary['total'] }} ulasan dari {{ $reviewSummary['eligible'] }} tiket diambil)
                </p>
                <p>
                    <strong>Sebaran bintang:</strong>
                    {{ implode(' · ', array_map(static fn (array $row): string => $row['rating'].'★: '.$row['total'], $reviewSummary['distribution'])) }}
                </p>
                <p>
                    <strong>Masalah teratasi:</strong>
                    {{ implode(' · ', array_map(static fn (array $opt): string => $opt['shortLabel'].': '.($reviewSummary['resolution'][$opt['value']] ?? 0), ReviewMeta::RESOLUTION_OPTIONS)) }}
                    &nbsp;|&nbsp;
                    <strong>Pelayanan admin:</strong>
                    {{ implode(' · ', array_map(static fn (array $opt): string => $opt['shortLabel'].': '.($reviewSummary['adminService'][$opt['value']] ?? 0), ReviewMeta::ADMIN_SERVICE_OPTIONS)) }}
                </p>
            </div>

            <table class="report-print-table">
                <thead>
                    <tr>
                        <th>Kode Service</th>
                        <th>Pelanggan</th>
                        <th>Teknisi</th>
                        <th class="is-num">Rating</th>
                        <th>Masalah</th>
                        <th>Admin</th>
                        <th>Komentar</th>
                        <th>Tanggal</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($report['reviews'] as $review)
                        @php
                            $resolutionBadge = ReviewMeta::resolutionBadge($review->resolution);
                            $adminBadge = ReviewMeta::adminServiceBadge($review->admin_service);
                        @endphp
                        <tr>
                            <td><strong>{{ $review->service?->service_code ?? '-' }}</strong></td>
                            <td>{{ $review->service?->customer?->name ?? '-' }}</td>
                            <td>{{ $review->technician?->name ?? '-' }}</td>
                            <td class="is-num">{{ $review->rating }} / 5</td>
                            <td>{{ $resolutionBadge['label'] ?? '-' }}</td>
                            <td>{{ $adminBadge['label'] ?? '-' }}</td>
                            <td>{{ $review->comment ?: '-' }}</td>
                            <td>{{ Format::dateText($review->created_at) }}</td>
                        </tr>
                    @empty
                        <tr>
                            <td class="is-empty" colspan="8">Belum ada ulasan pada periode ini.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </section>

        <p class="report-print-note">
            Keterangan: data tiket servis dan ulasan mengikuti filter tanggal masuk tiket; data pembayaran dan pendapatan jasa mengikuti filter tanggal pembayaran (refund mengurangi total).
        </p>

        <div class="report-print-signatures">
            <div>
                <span>Dibuat oleh,</span>
                <strong>{{ $currentUser?->name ?? '-' }}</strong>
                <small>{{ ActorLabel::roleLabel($currentUser?->role) }}</small>
            </div>
            <div>
                <span>Mengetahui,</span>
                <strong>&nbsp;</strong>
                <small>Pimpinan</small>
            </div>
        </div>
    </div>
@endsection

@push('scripts')
    <script>
        window.addEventListener('load', function () {
            window.print();
        });
    </script>
@endpush
