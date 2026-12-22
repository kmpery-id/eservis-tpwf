@extends('layouts.app')

@section('title', 'Tiket Servis')

@php
    use App\Support\Format;

    $columns = $isOffice
        ? ['Kode', 'Pelanggan', 'Perangkat', 'Teknisi', 'Status', 'Pembayaran', 'Tanggal']
        : ['Kode Tiket', 'Pelanggan', 'Perangkat', 'Teknisi', 'Status', 'Terakhir Diperbarui'];
@endphp

@section('content')
    <section
        class="page-stack"
        x-data="{}"
        @intake-cancel.window="$dispatch('close-modal', 'create-service-modal')"
    >
        <div class="page-heading">
            <div>
                <x-breadcrumbs :items="[
                    ['label' => 'Dashboard', 'href' => route('dashboard')],
                    ['label' => 'Tiket Servis'],
                ]" />
                <p class="eyebrow">{{ $isOffice ? 'Operasional Service' : 'Workspace Teknisi' }}</p>
                <h2>Tiket Servis</h2>
            </div>

            @if ($isOffice)
                <a
                    class="primary-button"
                    href="{{ route('services.create') }}"
                    @click.prevent="$dispatch('open-modal', 'create-service-modal')"
                >
                    <x-icon name="Plus" :size="16" />
                    Tiket Baru
                </a>
            @endif
        </div>

        <div class="panel">
            <form
                class="filter-bar service-filter-bar"
                method="GET"
                action="{{ route('services.index') }}"
                x-data="serviceFilterBar({
                    baseUrl: @js(route('services.index')),
                    isOffice: @js($isOffice),
                    isAdminService: @js($isAdminService),
                    q: @js($filters['q']),
                    status: @js($filters['status']),
                    paymentStatus: @js($filters['paymentStatus']),
                    technicianId: @js($filters['technicianId']),
                    dateFrom: @js($filters['dateFrom']),
                    dateTo: @js($filters['dateTo']),
                    onlyMine: @js($filters['owner'] === 'me'),
                })"
                @submit.prevent="submitNow()"
            >
                <input
                    aria-label="Cari tiket"
                    enterkeyhint="search"
                    name="q"
                    placeholder="Cari kode tiket, pelanggan, perangkat"
                    type="search"
                    value="{{ $filters['q'] }}"
                    x-model="q"
                    @input="onSearchInput()"
                >

                <div aria-label="Filter periode tanggal" class="native-period-filter" role="group">
                    <label class="native-period-preset">
                        <select
                            aria-label="Pilih periode"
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

                    <div
                        class="native-date-range"
                        x-show="periodMode === 'custom'"
                        @if ($filters['dateFrom'] === '' && $filters['dateTo'] === '')
                            style="display: none;"
                        @endif
                    >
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
                    aria-label="Filter status"
                    name="status"
                    x-model="status"
                    @change="applyNow()"
                >
                    @foreach ($statusOptions as $value => $label)
                        <option value="{{ $value }}" @selected($filters['status'] === $value)>{{ $label }}</option>
                    @endforeach
                </select>

                <select
                    aria-label="Filter teknisi"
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

                @if ($isOffice)
                    <select
                        aria-label="Filter pembayaran"
                        name="paymentStatus"
                        x-model="paymentStatus"
                        @change="applyNow()"
                    >
                        @foreach ($paymentStatusOptions as $value => $label)
                            <option value="{{ $value }}" @selected($filters['paymentStatus'] === $value)>{{ $label }}</option>
                        @endforeach
                    </select>
                @endif

                <div class="filter-actions">
                    @if ($isAdminService)
                        <input
                            type="hidden"
                            name="owner"
                            value="me"
                            :disabled="!onlyMine"
                            @disabled($filters['owner'] !== 'me')
                        >
                        <button
                            aria-pressed="{{ $filters['owner'] === 'me' ? 'true' : 'false' }}"
                            :aria-pressed="onlyMine ? 'true' : 'false'"
                            class="secondary-button filter-owner-toggle{{ $filters['owner'] === 'me' ? ' active' : '' }}"
                            :class="{ active: onlyMine }"
                            type="button"
                            @click="toggleOnlyMine()"
                        >Tiket saya</button>
                    @endif

                    <button
                        class="secondary-button filter-reset-button"
                        type="button"
                        :disabled="!hasActiveFilters"
                        @disabled(! $filters['hasActiveFilters'])
                        @click="resetFilters()"
                    >Reset</button>

                    <noscript>
                        <button class="primary-button" type="submit">Terapkan</button>
                    </noscript>
                </div>
            </form>

            <x-data-table
                :columns="$columns"
                :empty="$services->isEmpty()"
                x-data="clickableTable()"
            >
                @foreach ($services as $service)
                    @php
                        $detailUrl = route('services.show', [
                            'service' => $service,
                            'back' => $currentListUrl,
                        ]);
                        $deviceLabel = trim($service->device->device_type . ' - ' . trim($service->device->brand . ' ' . $service->device->model));
                    @endphp
                    <tr
                        class="is-row-link"
                        data-href="{{ $detailUrl }}"
                        @click="openRow($event, $el.dataset.href)"
                    >
                        @if ($isOffice)
                            @php
                                $summary = $summaries[$service->id];
                            @endphp
                            <td>
                                <a class="row-code-link" href="{{ $detailUrl }}">{{ $service->service_code }}</a>
                            </td>
                            <td>{{ $service->customer->name }}</td>
                            <td>{{ $deviceLabel }}</td>
                            <td>{{ $service->technician?->name ?? '-' }}</td>
                            <td><x-status-badge :status="$service->status" /></td>
                            <td><x-status-badge :status="$summary->paymentStatus" /></td>
                            <td>{{ Format::dateText($service->received_at) }}</td>
                        @else
                            <td>
                                <a class="row-code-link" href="{{ $detailUrl }}">{{ $service->service_code }}</a>
                            </td>
                            <td>{{ $service->customer->name }}</td>
                            <td>{{ $deviceLabel }}</td>
                            <td>{{ $service->technician?->name ?? 'Belum ditugaskan' }}</td>
                            <td><x-status-badge :status="$service->status" /></td>
                            <td>{{ Format::dateText($service->updated_at ?? $service->received_at) }}</td>
                        @endif
                    </tr>
                @endforeach
            </x-data-table>

            {{ $services->links() }}
        </div>

        @if ($isOffice)
            <x-modal
                name="create-service-modal"
                eyebrow="Service Intake"
                title="Buat Tiket Servis"
                :brand-head="true"
            >
                @include('services._intake-form', [
                    'presentation' => 'modal',
                    'idPrefix' => 'intake-modal-photo',
                    'technicians' => $technicians,
                    'deviceTypes' => $deviceTypes,
                    'serviceTypes' => $serviceTypes,
                    'claimServiceType' => $claimServiceType,
                ])
            </x-modal>
        @endif
    </section>
@endsection
