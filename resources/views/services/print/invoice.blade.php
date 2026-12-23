@extends('layouts.print')

@section('title', 'Ringkasan Pembayaran Servis — '.$service->service_code)
@section('page_size', 'A5 portrait')
@section('page_margin', '8mm')
@section('body_class', 'print-a5-portrait')
@section('sheet_class', 'receipt-print-canvas')

@php
    use App\Services\FinancialSummary;
    use App\Support\Format;
    use App\Support\StatusLabel;

    $isPaid = $financialSummary->paymentStatus === FinancialSummary::STATUS_LUNAS;
    $businessName = (string) ($business['name'] ?? config('business.name', 'E-Service TPWF'));
    $businessPhone = (string) ($business['phone'] ?? '');
@endphp

@section('toolbar')
    <div class="report-print-toolbar-inner receipt-print-toolbar-inner">
        <a class="secondary-button icon-button" href="{{ $backUrl }}">
            <x-icon name="ArrowLeft" :size="15" />
            Kembali
        </a>
        <div class="report-print-toolbar-actions">
            <span class="muted">Format cetak A5 portrait</span>
            <button class="primary-button icon-button" onclick="window.print()" type="button">
                <x-icon name="Printer" :size="15" />
                Cetak
            </button>
        </div>
    </div>
@endsection

@section('content')
    <article class="receipt-sheet receipt-sheet-preview payment-summary-sheet receipt-document is-a5-portrait">
        <img aria-hidden="true" alt="" class="receipt-watermark" src="{{ asset('images/brand-mark.svg') }}">
        <div class="receipt-document-content">
            @include('services.print._brand-header', [
                'business' => $business,
                'serviceCode' => $service->service_code,
            ])

            <h1 class="receipt-title">Ringkasan Pembayaran Servis</h1>

            <div class="receipt-field-grid payment-identity-grid">
                <div>
                    <span>Nama Pelanggan</span>
                    <strong>{{ $service->customer?->name ?? '-' }}</strong>
                </div>
                <div>
                    <span>Perangkat</span>
                    <strong>{{ $deviceLabel }}</strong>
                </div>
                <div>
                    <span>Status Servis</span>
                    <strong>{{ StatusLabel::text($service->status) }}</strong>
                </div>
                <div>
                    <span>Status Pembayaran</span>
                    <strong>{{ StatusLabel::text($financialSummary->paymentStatus) }}</strong>
                </div>
            </div>

            <div class="payment-report-body">
                <section class="receipt-table-section">
                    <h2 class="receipt-table-title">Rincian Jasa Disetujui</h2>
                    <x-data-table
                        :columns="['Jasa', 'Qty', 'Harga', 'Subtotal']"
                        :empty="empty($serviceFees)"
                    >
                        @foreach ($serviceFees as $item)
                            <tr>
                                <td>{{ $item['item_name'] }}</td>
                                <td>{{ $item['qty'] }}</td>
                                <td>{{ Format::rupiah($item['unit_price']) }}</td>
                                <td>{{ Format::rupiah($item['subtotal']) }}</td>
                            </tr>
                        @endforeach
                    </x-data-table>
                </section>

                <section class="receipt-table-section payment-components-section">
                    <h2 class="receipt-table-title">Biaya Terpisah di Kasir</h2>
                    @if (! empty($components))
                        <x-data-table
                            :columns="['Komponen', 'Qty', 'Catatan', 'Biaya']"
                            :empty="false"
                        >
                            @foreach ($components as $item)
                                <tr>
                                    <td>{{ $item['item_name'] }}</td>
                                    <td>{{ $item['qty'] }}</td>
                                    <td>{{ $item['description'] ?: '-' }}</td>
                                    <td>Terpisah di Kasir</td>
                                </tr>
                            @endforeach
                        </x-data-table>
                    @else
                        <p class="receipt-empty-row">Tidak ada komponen tambahan yang disetujui.</p>
                    @endif
                    <p class="receipt-component-note">Biaya komponen ditangani dan dibayar terpisah di kasir di luar E-Service, serta tidak termasuk Total Jasa.</p>
                </section>

                @if (! empty($payments))
                    <section class="receipt-table-section payment-history-section">
                        <h2 class="receipt-table-title">Riwayat Transaksi</h2>
                        <x-data-table
                            :columns="['Tanggal', 'Jenis', 'Metode', 'Nominal', 'Penerima']"
                            :empty="false"
                        >
                            @foreach ($payments as $payment)
                                <tr>
                                    <td>{{ Format::dateText($payment['paid_at']) }}</td>
                                    <td>{{ $payment['payment_type_label'] }}</td>
                                    <td>{{ $payment['payment_method_label'] }}</td>
                                    <td>
                                        @if ($payment['is_refund'])
                                            <span class="payment-amount-refund">{{ Format::rupiah($payment['signed_amount']) }}</span>
                                        @else
                                            {{ Format::rupiah($payment['signed_amount']) }}
                                        @endif
                                    </td>
                                    <td>{{ $payment['receiver_name'] }}</td>
                                </tr>
                            @endforeach
                        </x-data-table>
                    </section>
                @endif
            </div>

            <div class="payment-report-footer">
                <div class="payment-print-total">
                    <div>
                        <span>Total Jasa</span>
                        <strong>{{ Format::rupiah($financialSummary->serviceCost) }}</strong>
                    </div>
                    <div>
                        <span>Terbayar</span>
                        <strong>{{ Format::rupiah($financialSummary->paid) }}</strong>
                    </div>
                    <div class="is-balance">
                        <span>Sisa Tagihan</span>
                        <strong>{{ Format::rupiah($financialSummary->remaining) }}</strong>
                    </div>
                </div>

                @if ($isPaid)
                    <div class="payment-paid-stamp-row">
                        <div class="paid-service-stamp" aria-label="Stempel lunas {{ $businessName }}">
                            <img alt="" aria-hidden="true" src="{{ asset('images/brand-mark.svg') }}">
                            <span>
                                <small>{{ $businessName }}</small>
                                <strong>LUNAS</strong>
                                <small>{{ $businessPhone }}</small>
                            </span>
                        </div>
                    </div>
                @endif

                <div class="receipt-footer payment-summary-footer">
                    <div class="receipt-signature">
                        <span>Admin Service</span>
                        <strong>{{ $adminName }}</strong>
                    </div>
                    <div class="receipt-signature">
                        <span>Pelanggan</span>
                        <strong>{{ $service->customer?->name ?? '-' }}</strong>
                    </div>
                </div>
            </div>
        </div>
    </article>
@endsection

@if ($autoPrint)
    @push('scripts')
        <script>
            window.addEventListener('load', function () {
                window.print();
            });
        </script>
    @endpush
@endif
