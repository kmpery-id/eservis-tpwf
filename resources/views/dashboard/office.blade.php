@extends('layouts.app')

@section('title', 'Dashboard')

@php
    use App\Support\Format;

    $adminStatuses = [
        ['label' => 'Service Masuk', 'value' => $data['masuk'], 'status' => 'MASUK'],
        ['label' => 'Menunggu Review', 'value' => $data['menungguReview'], 'status' => 'MENUNGGU_REVIEW_ADMIN'],
        ['label' => 'Menunggu Persetujuan', 'value' => $data['menungguPersetujuan'], 'status' => 'MENUNGGU_PERSETUJUAN'],
        ['label' => 'Menunggu Diambil', 'value' => $data['menungguDiambil'], 'status' => 'MENUNGGU_DIAMBIL'],
    ];

    $queueTotals = [
        'all' => $data['adminActionCount'],
        'review' => $data['menungguReview'],
        'contact' => $data['selesai'],
        'handover' => $data['menungguDiambil'],
    ];

    $segmentedTabs = array_map(
        static fn (array $item): array => [
            'id' => $item['key'],
            'label' => $item['label'],
            'count' => $queueTotals[$item['key']] ?? 0,
        ],
        $queueFilters,
    );
@endphp

@section('content')
    <section
        class="page-stack dashboard-page"
        x-data="{}"
        @intake-cancel.window="$dispatch('close-modal', 'create-service-modal')"
    >
        <header class="dashboard-heading">
            <div>
                <p class="eyebrow">Operasional Admin</p>
                <h2>Dashboard</h2>
                <p class="dashboard-heading-copy">
                    @if ($isMine)
                        Antrian tiket yang Anda terima dan ringkasan bulan {{ $monthLabel }}.
                    @else
                        Antrian seluruh admin dan ringkasan bulan {{ $monthLabel }}.
                        @if ($isKepalaToko)
                            Data keseluruhan ada di menu Laporan.
                        @endif
                    @endif
                </p>
            </div>

            <a
                class="primary-button dashboard-heading-action"
                href="{{ route('services.create') }}"
                @click.prevent="$dispatch('open-modal', 'create-service-modal')"
            >
                <x-icon name="Plus" :size="16" />
                Tiket Baru
            </a>
        </header>

        <div class="dashboard-highlight-grid admin-highlights">
            <a class="dashboard-highlight-card tone-neutral is-link" href="{{ route('services.index') }}">
                <span class="dashboard-highlight-icon" aria-hidden="true">
                    <x-icon name="ClipboardList" :size="20" />
                </span>
                <div>
                    <span class="dashboard-highlight-label">Tiket Masuk Bulan Ini</span>
                    <strong>{{ $data['monthReceived'] }}</strong>
                    <small>{{ $data['monthCompleted'] }} selesai · bulan lalu {{ $data['previousMonthReceived'] }} tiket</small>
                </div>
                <x-icon name="ArrowRight" :size="16" class="dashboard-highlight-go" />
            </a>

            <a
                class="dashboard-highlight-card tone-amber is-link"
                href="{{ route('services.index', array_filter(['status' => 'MENUNGGU_REVIEW_ADMIN,SELESAI,MENUNGGU_DIAMBIL', 'owner' => $isMine ? 'me' : null])) }}"
            >
                <span class="dashboard-highlight-icon" aria-hidden="true">
                    <x-icon name="Inbox" :size="20" />
                </span>
                <div>
                    <span class="dashboard-highlight-label">Perlu Tindakan</span>
                    <strong>{{ $data['adminActionCount'] }}</strong>
                    <small>{{ $isMine ? 'Tiket saya yang menunggu tindakan' : 'Antrian bersama saat ini' }}</small>
                </div>
                <x-icon name="ArrowRight" :size="16" class="dashboard-highlight-go" />
            </a>

            <a
                class="dashboard-highlight-card tone-green is-link"
                href="{{ route('services.index', ['status' => 'PROSES']) }}"
            >
                <span class="dashboard-highlight-icon" aria-hidden="true">
                    <x-icon name="Wrench" :size="20" />
                </span>
                <div>
                    <span class="dashboard-highlight-label">Dalam Proses</span>
                    <strong>{{ $data['proses'] }}</strong>
                    <small>Diperiksa atau dikerjakan teknisi saat ini</small>
                </div>
                <x-icon name="ArrowRight" :size="16" class="dashboard-highlight-go" />
            </a>

            @if ($isKepalaToko)
                <a class="dashboard-highlight-card tone-blue is-hero is-link" href="{{ route('reports.index') }}">
                    <span class="dashboard-highlight-icon" aria-hidden="true">
                        <x-icon name="Banknote" :size="20" />
                    </span>
                    <div>
                        <span class="dashboard-highlight-label">Pendapatan Bulan Ini</span>
                        <strong>{{ Format::rupiah($data['monthlyServiceIncome']) }}</strong>
                        <small>Bulan lalu {{ Format::rupiah($data['previousMonthlyIncome']) }}</small>
                    </div>
                    <x-icon name="ArrowRight" :size="16" class="dashboard-highlight-go" />
                </a>
            @else
                <article class="dashboard-highlight-card tone-blue">
                    <span class="dashboard-highlight-icon" aria-hidden="true">
                        <x-icon name="UserCheck" :size="20" />
                    </span>
                    <div>
                        <span class="dashboard-highlight-label">Tiket Saya Bulan Ini</span>
                        <strong>{{ $data['myMonthIntake'] }}</strong>
                        <small>
                            Pembayaran diterima hari ini {{ Format::rupiah($data['myPaymentsToday']['total']) }}
                            ({{ $data['myPaymentsToday']['count'] }} transaksi)
                        </small>
                    </div>
                </article>
            @endif
        </div>

        <div class="dashboard-status-strip admin-status-strip" aria-label="Status operasional service">
            @foreach ($adminStatuses as $item)
                <a
                    class="dashboard-status-item is-link"
                    href="{{ route('services.index', ['status' => $item['status']]) }}"
                >
                    <span>{{ $item['label'] }}</span>
                    <strong>{{ $item['value'] }}</strong>
                </a>
            @endforeach
        </div>

        <div class="dashboard-main-grid">
            <section
                class="panel dashboard-panel dashboard-queue-panel"
                x-data="dashboardQueue({ initialTab: @js($activeQueue) })"
            >
                <div class="dashboard-panel-heading">
                    <div>
                        <span class="dashboard-panel-kicker">{{ $isMine ? 'Antrean Saya' : 'Antrean Bersama' }}</span>
                        <h3>{{ $isMine ? 'Tindak Lanjut Saya' : 'Tindak Lanjut Admin' }}</h3>
                    </div>
                    <x-icon name="SearchCheck" :size="19" />
                </div>

                <div class="queue-tabs">
                    <x-segmented-tabs
                        :tabs="$segmentedTabs"
                        :active="$activeQueue"
                        aria-label="Saring antrean"
                        id-prefix="queue-tab"
                        panel-id="queue-tab-panel"
                        size="sm"
                        @tab-change="selectQueueTab($event.detail.id)"
                    />

                    <noscript>
                        <nav class="queue-tabs-noscript" aria-label="Saring antrean">
                            @foreach ($queueFilters as $filter)
                                <a
                                    class="{{ $activeQueue === $filter['key'] ? 'primary-button' : 'secondary-button' }}"
                                    href="{{ route('dashboard', ['queue' => $filter['key']]) }}"
                                >
                                    {{ $filter['label'] }} ({{ $queueTotals[$filter['key']] ?? 0 }})
                                </a>
                            @endforeach
                        </nav>
                    </noscript>
                </div>

                <div id="queue-tab-panel">
                    @foreach ($queueFilters as $filter)
                        @php
                            $tabKey = $filter['key'];
                            $rows = $data['adminQueue'][$tabKey] ?? collect();
                            $total = $queueTotals[$tabKey] ?? 0;
                            $listUrl = route('services.index', array_filter([
                                'status' => $filter['statuses'],
                                'owner' => $isMine ? 'me' : null,
                            ]));
                        @endphp

                        <div
                            id="queue-tab-panel-{{ $tabKey }}"
                            aria-labelledby="queue-tab-{{ $tabKey }}"
                            role="tabpanel"
                            data-queue-tab="{{ $tabKey }}"
                            x-show="queueTab === @js($tabKey)"
                            @if ($tabKey !== $activeQueue) x-cloak @endif
                        >
                            <x-data-table
                                :columns="['Kode', 'Pelanggan', 'Perangkat', 'Status', 'Menunggu']"
                                :empty="$rows->isEmpty()"
                                empty-text="Belum ada data."
                                x-data="clickableTable()"
                            >
                                @foreach ($rows as $service)
                                    @php
                                        $detailUrl = route('services.show', [
                                            'service' => $service,
                                            'back' => '/dashboard',
                                        ]);
                                        $isLate = ($service->waiting_minutes ?? 0) >= $lateMinutes;
                                    @endphp
                                    <tr
                                        class="is-row-link"
                                        data-href="{{ $detailUrl }}"
                                        @click="openRow($event, $el.dataset.href)"
                                    >
                                        <td>
                                            <a class="row-code-link queue-code" data-page-slide="push" href="{{ $detailUrl }}">
                                                {{ $service->service_code }}
                                            </a>
                                        </td>
                                        <td>{{ $service->customer_name }}</td>
                                        <td>{{ trim($service->brand.' '.$service->model) }}</td>
                                        <td><x-status-badge :status="$service->status" /></td>
                                        <td>
                                            <span
                                                class="queue-waiting{{ $isLate ? ' is-late' : '' }}"
                                                @if ($service->waiting_since)
                                                    title="Sejak {{ Format::dateText($service->waiting_since) }}"
                                                @endif
                                            >{{ Format::waitingText($service->waiting_minutes) }}</span>
                                        </td>
                                    </tr>
                                @endforeach
                            </x-data-table>

                            <div class="queue-footer">
                                <span>Menampilkan {{ $rows->count() }} dari {{ $total }} · paling lama menunggu di atas</span>
                                @if ($total > 0)
                                    <a class="table-link" href="{{ $listUrl }}">
                                        Lihat semua di Tiket Servis
                                        <x-icon name="ArrowRight" :size="13" />
                                    </a>
                                @endif
                            </div>
                        </div>
                    @endforeach
                </div>
            </section>

            <section class="panel dashboard-panel dashboard-latest-panel">
                <div class="dashboard-panel-heading">
                    <div>
                        <span class="dashboard-panel-kicker">Aktivitas Terbaru</span>
                        <h3>Service Terbaru</h3>
                    </div>
                    <x-icon name="Clock3" :size="19" />
                </div>

                <div class="dashboard-latest-list">
                    @forelse ($data['latest'] as $service)
                        <a
                            class="dashboard-latest-row"
                            data-page-slide="push"
                            href="{{ route('services.show', ['service' => $service, 'back' => '/dashboard']) }}"
                        >
                            <span class="dashboard-latest-marker" aria-hidden="true">
                                <x-icon name="CheckCircle2" :size="14" />
                            </span>
                            <span class="dashboard-latest-copy">
                                <strong>{{ $service->service_code }}</strong>
                                <small>{{ $service->customer_name }} · {{ trim($service->brand.' '.$service->model) }}</small>
                            </span>
                            <span class="dashboard-latest-meta">
                                <x-status-badge :status="$service->status" />
                                <small>{{ Format::dateText($service->received_at) }}</small>
                            </span>
                        </a>
                    @empty
                        <p class="muted">Belum ada service.</p>
                    @endforelse
                </div>

                <a class="dashboard-panel-link" href="{{ route('services.index') }}">
                    Buka semua tiket
                    <x-icon name="ArrowRight" :size="14" />
                </a>
            </section>
        </div>

        <x-modal
            name="create-service-modal"
            eyebrow="Service Intake"
            title="Buat Tiket Servis"
            :brand-head="true"
            :open="$errors->any()"
        >
            @include('services._intake-form', [
                'presentation' => 'modal',
                'idPrefix' => 'intake-dashboard-photo',
                'technicians' => $technicians,
                'deviceTypes' => $deviceTypes,
                'serviceTypes' => $serviceTypes,
                'claimServiceType' => $claimServiceType,
            ])
        </x-modal>
    </section>
@endsection
