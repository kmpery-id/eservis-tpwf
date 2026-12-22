{{-- TODO(T07): Ganti halaman detail sementara ini dengan halaman detail tiket lengkap di T07. --}}
@extends('layouts.app')

@section('title', $service->service_code)

@section('content')
    <section class="page-stack">
        <div class="page-heading">
            <div>
                <x-breadcrumbs :items="[
                    ['label' => 'Dashboard', 'href' => route('dashboard')],
                    ['label' => 'Tiket Servis', 'href' => route('services.index')],
                    ['label' => $service->service_code],
                ]" />
                <h2>{{ $service->service_code }}</h2>
            </div>
            <div class="search-inline">
                <x-status-badge :status="$service->status" />
                <a class="secondary-button" href="{{ route('services.create') }}">Buat Tiket Baru</a>
            </div>
        </div>

        @if (session('status'))
            <p class="success-text">{{ session('status') }}</p>
        @endif

        <div class="panel">
            <h3>Ringkasan Tiket</h3>
            <dl class="description-list">
                <dt>Kode Tiket</dt>
                <dd>{{ $service->service_code }}</dd>

                <dt>Status</dt>
                <dd><x-status-badge :status="$service->status" /></dd>

                <dt>Jenis Servis</dt>
                <dd>{{ $service->service_type }}</dd>

                <dt>Teknisi</dt>
                <dd>
                    @if ($service->service_type === \App\Models\Service::TYPE_WARRANTY_CLAIM)
                        Claim Garansi
                    @else
                        {{ $service->technician?->name ?? 'Belum ditugaskan' }}
                    @endif
                </dd>

                <dt>Pelanggan</dt>
                <dd>{{ $service->customer->name }} ({{ $service->customer->phone }})</dd>

                <dt>Perangkat</dt>
                <dd>{{ trim($service->device->device_type . ' ' . $service->device->brand . ' ' . $service->device->model) }}</dd>

                <dt>Keluhan</dt>
                <dd>{{ $service->complaint }}</dd>

                <dt>Jumlah Foto</dt>
                <dd>{{ $photos->count() }} foto</dd>
            </dl>

            @if ($photos->isNotEmpty())
                <div class="photo-preview-grid">
                    @foreach ($photos as $index => $photo)
                        <figure class="photo-preview-card">
                            <a href="{{ route('photos.show', $photo->public_token) }}" target="_blank" rel="noopener">
                                <img
                                    src="{{ route('photos.show', $photo->public_token) }}"
                                    alt="Foto kondisi awal {{ $index + 1 }}"
                                >
                            </a>
                            <figcaption>{{ $photo->original_name ?: 'Foto ' . ($index + 1) }}</figcaption>
                        </figure>
                    @endforeach
                </div>
            @endif
        </div>
    </section>
@endsection
