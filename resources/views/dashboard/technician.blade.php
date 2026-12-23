@extends('layouts.app')

@section('title', 'Dashboard')

@php
    use App\Support\Format;

    $currentUser = auth()->user();
    $completed = $data['monthCompleted'];
    $serviceValue = $data['monthServiceValue'];
    $avgValue = $completed > 0 ? (int) round($serviceValue / $completed) : 0;

    $ratingDisplay = $data['monthAvgRating'] !== null
        ? '★ '.number_format($data['monthAvgRating'], 1, '.', '')
        : '-';

    $technicianStatuses = [
        [
            'label' => 'Tiket Aktif',
            'value' => $data['activeTickets'],
            'href' => route('services.index', ['technicianId' => $currentUser->id]),
        ],
        [
            'label' => 'Perlu Diperiksa',
            'value' => $data['needsCheck'],
            'href' => route('services.index', ['status' => 'MASUK,DICEK', 'technicianId' => $currentUser->id]),
        ],
        [
            'label' => 'Menunggu Persetujuan',
            'value' => $data['waitingApproval'],
            'href' => route('services.index', ['status' => 'MENUNGGU_PERSETUJUAN', 'technicianId' => $currentUser->id]),
        ],
        [
            'label' => 'Dalam Proses',
            'value' => $data['inProgress'],
            'href' => route('services.index', ['status' => 'PROSES,MENUNGGU_SPAREPART', 'technicianId' => $currentUser->id]),
        ],
        [
            'label' => 'Rating Bulan Ini',
            'value' => $ratingDisplay,
            'href' => null,
            'title' => $data['monthReviewCount'] > 0 ? $data['monthReviewCount'].' ulasan bulan ini' : null,
        ],
    ];
@endphp

@section('content')
    <section class="page-stack dashboard-page">
        <header class="dashboard-heading">
            <div>
                <p class="eyebrow">Workspace Teknisi</p>
                <h2>Dashboard</h2>
                <p class="dashboard-heading-copy">
                    Ringkasan pekerjaan {{ $currentUser->name }} bulan {{ $monthLabel }}.
                </p>
            </div>

            <a class="secondary-button dashboard-heading-action" href="{{ route('services.index') }}">
                Lihat Semua Tiket
                <x-icon name="ArrowRight" :size="15" />
            </a>
        </header>

        <div class="dashboard-highlight-grid technician-highlights">
            <article class="dashboard-highlight-card tone-green">
                <span class="dashboard-highlight-icon" aria-hidden="true">
                    <x-icon name="ClipboardList" :size="20" />
                </span>
                <div>
                    <span class="dashboard-highlight-label">Selesai Bulan Ini</span>
                    <strong>{{ $completed }}</strong>
                    <small>
                        @if ($data['monthReviewCount'] > 0)
                            {{ $data['monthReviewCount'] }} ulasan pelanggan bulan {{ $monthLabel }}
                        @else
                            Tiket selesai bulan {{ $monthLabel }}
                        @endif
                    </small>
                </div>
            </article>

            <article class="dashboard-highlight-card tone-blue is-hero">
                <span class="dashboard-highlight-icon" aria-hidden="true">
                    <x-icon name="Banknote" :size="20" />
                </span>
                <div>
                    <span class="dashboard-highlight-label">Nilai Jasa Bulan Ini</span>
                    <strong>{{ Format::rupiah($serviceValue) }}</strong>
                    <small>
                        @if ($completed > 0)
                            Rata-rata {{ Format::rupiah($avgValue) }} per tiket selesai
                        @else
                            Dari tiket yang selesai bulan ini
                        @endif
                    </small>
                </div>
            </article>
        </div>

        <div class="dashboard-status-strip" aria-label="Status tiket teknisi">
            @foreach ($technicianStatuses as $item)
                @if ($item['href'] !== null)
                    <a class="dashboard-status-item is-link" href="{{ $item['href'] }}">
                        <span>{{ $item['label'] }}</span>
                        <strong>{{ $item['value'] }}</strong>
                    </a>
                @else
                    <div
                        class="dashboard-status-item"
                        @if (! empty($item['title'])) title="{{ $item['title'] }}" @endif
                    >
                        <span>{{ $item['label'] }}</span>
                        <strong>{{ $item['value'] }}</strong>
                    </div>
                @endif
            @endforeach
        </div>

        <section class="panel dashboard-panel">
            <div class="dashboard-panel-heading">
                <div>
                    <span class="dashboard-panel-kicker">Pekerjaan Saya</span>
                    <h3>Tiket Ditugaskan ke Saya</h3>
                </div>
                <span class="dashboard-panel-count">{{ $data['assignedTickets']->count() }} perlu tindakan</span>
            </div>

            <x-data-table
                :columns="['Kode Tiket', 'Pelanggan', 'Perangkat', 'Status', 'Terakhir Diperbarui', 'Aksi']"
                :empty="$data['assignedTickets']->isEmpty()"
                empty-text="Belum ada tiket yang ditugaskan."
                x-data="clickableTable()"
            >
                @foreach ($data['assignedTickets'] as $service)
                    @php
                        $detailUrl = route('services.show', [
                            'service' => $service,
                            'back' => '/dashboard',
                        ]);
                        $deviceLabel = trim($service->device_type.' - '.trim($service->brand.' '.$service->model));
                    @endphp
                    <tr
                        class="is-row-link"
                        data-href="{{ $detailUrl }}"
                        @click="openRow($event, $el.dataset.href)"
                    >
                        <td>
                            <a class="row-code-link" data-page-slide="push" href="{{ $detailUrl }}">{{ $service->service_code }}</a>
                        </td>
                        <td>{{ $service->customer_name }}</td>
                        <td>{{ $deviceLabel }}</td>
                        <td><x-status-badge :status="$service->status" /></td>
                        <td>{{ Format::dateText($service->updated_at ?? $service->received_at) }}</td>
                        <td>
                            <a class="table-link" data-page-slide="push" href="{{ $detailUrl }}">Lihat</a>
                        </td>
                    </tr>
                @endforeach
            </x-data-table>

            <a class="dashboard-panel-link" href="{{ route('services.index') }}">
                Buka semua tiket
                <x-icon name="ArrowRight" :size="14" />
            </a>
        </section>
    </section>
@endsection
