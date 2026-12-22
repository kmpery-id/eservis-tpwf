@extends('layouts.app')

@section('title', 'Perangkat')

@php
    $isEdit = $selectedDevice !== null;
    $currentPage = $devices->currentPage();
    $baseQuery = array_filter([
        'q' => $q !== '' ? $q : null,
        'customerId' => $customerId,
        'page' => $currentPage > 1 ? $currentPage : null,
    ], fn ($value): bool => $value !== null);

    $defaultCustomerId = $selectedDevice?->customer_id
        ?? $customerId
        ?? $customerOptions->first()?->id;
    $selectedCustomerId = (string) old('customer_id', $defaultCustomerId !== null ? (string) $defaultCustomerId : '');
@endphp

@section('content')
    <section class="page-stack">
        <div class="page-heading">
            <div>
                <p class="eyebrow">Master</p>
                <x-breadcrumbs :items="[
                    ['label' => 'Dashboard', 'href' => route('dashboard')],
                    ['label' => 'Perangkat'],
                ]" />
                <h2>Perangkat</h2>
            </div>
        </div>

        <div class="two-column">
            <div class="panel">
                <h3>{{ $isEdit ? 'Edit Perangkat' : 'Tambah Perangkat' }}</h3>

                <form
                    class="form-grid"
                    method="POST"
                    action="{{ $isEdit ? route('devices.update', $selectedDevice) : route('devices.store') }}"
                >
                    @csrf
                    @if ($isEdit)
                        @method('PUT')
                    @endif

                    <select name="customer_id" aria-label="Pelanggan perangkat">
                        @if ($customerOptions->isEmpty())
                            <option value="">Belum ada pelanggan</option>
                        @else
                            @foreach ($customerOptions as $customerOption)
                                <option
                                    value="{{ $customerOption->id }}"
                                    @selected($selectedCustomerId === (string) $customerOption->id)
                                >
                                    {{ $customerOption->name }}
                                </option>
                            @endforeach
                        @endif
                    </select>

                    <input
                        name="device_type"
                        type="text"
                        placeholder="Jenis perangkat"
                        value="{{ old('device_type', $selectedDevice?->device_type ?? 'Laptop') }}"
                    >
                    <input
                        name="brand"
                        type="text"
                        placeholder="Merk"
                        value="{{ old('brand', $selectedDevice?->brand ?? '') }}"
                    >
                    <input
                        name="model"
                        type="text"
                        placeholder="Model"
                        value="{{ old('model', $selectedDevice?->model ?? '') }}"
                    >
                    <input
                        name="serial_number"
                        type="text"
                        placeholder="Serial number optional"
                        value="{{ old('serial_number', $selectedDevice?->serial_number ?? '') }}"
                    >
                    <textarea
                        name="notes"
                        placeholder="Catatan optional"
                    >{{ old('notes', $selectedDevice?->notes ?? '') }}</textarea>

                    @if ($errors->any())
                        <p class="error-text">{{ $errors->first() }}</p>
                    @endif
                    @if (session('status'))
                        <p class="success-text">{{ session('status') }}</p>
                    @endif

                    <div class="search-inline">
                        <button class="primary-button" type="submit" @disabled($customerOptions->isEmpty())>
                            {{ $isEdit ? 'Update Perangkat' : 'Simpan Perangkat' }}
                        </button>
                        @if ($isEdit)
                            <a class="secondary-button" href="{{ route('devices.index', $baseQuery) }}">
                                Batal
                            </a>
                        @endif
                    </div>
                </form>
            </div>

            <div class="panel">
                <div class="section-title">
                    <h3>Data Perangkat</h3>
                    <form class="search-inline" method="GET" action="{{ route('devices.index') }}">
                        @if ($customerId !== null)
                            <input type="hidden" name="customerId" value="{{ $customerId }}">
                        @endif
                        <input
                            name="q"
                            type="text"
                            placeholder="Cari perangkat/pelanggan"
                            value="{{ $q }}"
                        >
                        <button class="secondary-button" type="submit">Cari</button>
                    </form>
                </div>

                <x-data-table
                    :columns="['Pelanggan', 'Jenis', 'Merk/Model', 'Serial', 'Aksi']"
                    :empty="$devices->isEmpty()"
                >
                    @foreach ($devices as $device)
                        <tr>
                            <td>{{ $device->customer_name }}</td>
                            <td>{{ $device->device_type }}</td>
                            <td>{{ $device->brand }} {{ $device->model }}</td>
                            <td>{{ $device->serial_number ?: '-' }}</td>
                            <td>
                                <a
                                    class="table-link"
                                    href="{{ route('devices.index', array_merge($baseQuery, ['selected' => $device->id])) }}"
                                >
                                    Detail
                                </a>
                            </td>
                        </tr>
                    @endforeach
                </x-data-table>

                {{ $devices->links() }}
            </div>
        </div>

        @if ($selectedDevice)
            <div class="panel">
                <div class="section-title">
                    <div>
                        <p class="eyebrow">Detail Perangkat</p>
                        <h3>{{ $selectedDevice->device_type }} {{ $selectedDevice->brand }} {{ $selectedDevice->model }}</h3>
                    </div>
                </div>

                <dl class="description-list">
                    <dt>Pemilik</dt>
                    <dd>{{ $selectedDevice->customer?->name ?? '-' }} - {{ $selectedDevice->customer?->phone ?: '-' }}</dd>
                    <dt>Serial</dt>
                    <dd>{{ $selectedDevice->serial_number ?: '-' }}</dd>
                    <dt>Catatan</dt>
                    <dd>{{ $selectedDevice->notes ?: '-' }}</dd>
                </dl>

                <h3>Histori Service Perangkat</h3>
                <x-data-table
                    :columns="['Kode', 'Pelanggan', 'Status', 'Tanggal']"
                    :empty="$selectedDevice->services->isEmpty()"
                >
                    @foreach ($selectedDevice->services as $service)
                        <tr>
                            <td>
                                {{-- TODO(T07): gunakan route('services.show', $service) setelah rute detail servis dibuat --}}
                                <a class="row-code-link" href="{{ url('/services/' . $service->id) }}">
                                    {{ $service->service_code }}
                                </a>
                            </td>
                            <td>{{ $service->customer?->name ?? '-' }}</td>
                            <td>
                                <x-status-badge :status="$service->status" />
                            </td>
                            <td>{{ \App\Support\Format::dateText($service->received_at) }}</td>
                        </tr>
                    @endforeach
                </x-data-table>
            </div>
        @endif
    </section>
@endsection
