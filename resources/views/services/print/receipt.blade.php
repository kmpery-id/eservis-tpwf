@extends('layouts.print')

@section('title', 'Tanda Terima Barang Servis — '.$service->service_code)
@section('page_size', 'A5 portrait')
@section('page_margin', '8mm')
@section('body_class', 'print-a5-portrait')
@section('sheet_class', 'receipt-print-canvas')

@php
    use App\Models\Service;
    use App\Support\Format;
    use App\Support\StatusLabel;

    $brandModel = trim(implode(' ', array_filter([
        $service->device?->brand,
        $service->device?->model,
    ], static fn (?string $part): bool => $part !== null && trim($part) !== '')));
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
    <article class="receipt-sheet receipt-sheet-preview receipt-document is-a5-portrait">
        <img aria-hidden="true" alt="" class="receipt-watermark" src="{{ asset('images/brand-mark.svg') }}">
        <div class="receipt-document-content">
            @include('services.print._brand-header', [
                'business' => $business,
                'serviceCode' => $service->service_code,
            ])

            <h1 class="receipt-title">Tanda Terima Barang Servis</h1>

            <div class="receipt-field-grid receipt-customer-grid">
                <div>
                    <span>Nama Pelanggan</span>
                    <strong>{{ $service->customer?->name ?? '-' }}</strong>
                </div>
                <div>
                    <span>Telepon</span>
                    <strong>{{ $service->customer?->phone ?? '-' }}</strong>
                </div>
                <div>
                    <span>Tanggal Masuk</span>
                    <strong>{{ Format::dateText($service->received_at) }}</strong>
                </div>
                <div>
                    <span>Status</span>
                    <strong>{{ StatusLabel::text($service->status) }}</strong>
                </div>
                <div>
                    <span>Jenis Perangkat</span>
                    <strong>{{ $service->device?->device_type ?? '-' }}</strong>
                </div>
                <div>
                    <span>Merk / Model</span>
                    <strong>{{ $brandModel !== '' ? $brandModel : '-' }}</strong>
                </div>
                <div>
                    <span>Serial Number</span>
                    <strong>{{ $service->device?->serial_number ?: '-' }}</strong>
                </div>
                <div>
                    <span>Kelengkapan</span>
                    <strong>{{ $service->accessories ?: '-' }}</strong>
                </div>
                <div>
                    <span>Estimasi Selesai</span>
                    <strong>{{ Format::dateText($service->estimated_completion) }}</strong>
                </div>
                <div>
                    <span>Jenis Layanan</span>
                    <strong>{{ $service->service_type ?: Service::TYPE_GENERAL }}</strong>
                </div>
            </div>

            <div class="receipt-body-grid">
                <div class="receipt-note-block">
                    <h4>Keluhan &amp; Kondisi Awal</h4>
                    <p><span>Keluhan</span>{{ $service->complaint }}</p>
                    <p><span>Kondisi</span>{{ $service->condition_received }}</p>
                </div>
                <div class="receipt-terms-block">
                    <h4>Ketentuan Servis</h4>
                    <ol class="receipt-terms">
                        <li>Barang diterima sesuai kondisi awal yang dicatat.</li>
                        <li>Tanda terima dibawa saat pengambilan barang.</li>
                        <li>Status servis dapat dipantau melalui QR tracking.</li>
                        <li>DP {{ Format::rupiah($dpTotal) }}; biaya final mengikuti konfirmasi pelanggan.</li>
                    </ol>
                </div>
            </div>

            <div class="receipt-footer-area">
                <div class="receipt-footer">
                    <div class="receipt-signature">
                        <span>Pelanggan</span>
                        <strong>{{ $service->customer?->name ?? '-' }}</strong>
                    </div>
                    <div class="receipt-signature">
                        <span>Petugas Penerima</span>
                        <strong>{{ $staffName }}</strong>
                    </div>
                    <div class="receipt-qr-block" data-tracking-url="{{ $trackingUrl }}">
                        @if ($trackingQrSvg !== null)
                            {!! $trackingQrSvg !!}
                        @endif
                        <span>Pindai untuk tracking</span>
                    </div>
                </div>
                <p class="receipt-tracking-url">{{ $trackingUrl }}</p>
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
