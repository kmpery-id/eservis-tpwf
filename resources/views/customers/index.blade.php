@extends('layouts.app')

@section('title', 'Pelanggan')

@php
    $isEdit = $selectedCustomer !== null;
    $currentPage = $customers->currentPage();
    $baseQuery = array_filter([
        'q' => $q !== '' ? $q : null,
        'page' => $currentPage > 1 ? $currentPage : null,
    ], fn ($value): bool => $value !== null);

    $existingCustomers = collect($customers->items())
        ->map(fn (\App\Models\Customer $item): array => [
            'id' => $item->id,
            'name' => $item->name,
            'phone' => $item->phone,
            'normalized_phone' => $item->normalized_phone,
        ])
        ->values()
        ->all();

    $phoneValue = (string) old('phone', $selectedCustomer?->phone ?? '');
@endphp

@section('content')
    <section class="page-stack">
        <div class="page-heading">
            <div>
                <p class="eyebrow">Master</p>
                <x-breadcrumbs :items="[
                    ['label' => 'Dashboard', 'href' => route('dashboard')],
                    ['label' => 'Pelanggan'],
                ]" />
                <h2>Pelanggan</h2>
            </div>
        </div>

        <div class="two-column">
            <div class="panel">
                <h3>{{ $isEdit ? 'Edit Pelanggan' : 'Tambah Pelanggan' }}</h3>

                <form
                    class="form-grid"
                    method="POST"
                    action="{{ $isEdit ? route('customers.update', $selectedCustomer) : route('customers.store') }}"
                    x-data="customerForm({
                        currentId: @js($selectedCustomer?->id ?? 0),
                        initialPhone: @js($phoneValue),
                        customers: @js($existingCustomers),
                    })"
                >
                    @csrf
                    @if ($isEdit)
                        @method('PUT')
                    @endif

                    <input
                        name="name"
                        type="text"
                        placeholder="Nama pelanggan"
                        value="{{ old('name', $selectedCustomer?->name ?? '') }}"
                        autocomplete="name"
                    >
                    <input
                        name="phone"
                        type="text"
                        placeholder="Nomor HP"
                        value="{{ $phoneValue }}"
                        x-model="phone"
                        autocomplete="tel"
                    >
                    <textarea
                        name="address"
                        placeholder="Alamat"
                    >{{ old('address', $selectedCustomer?->address ?? '') }}</textarea>

                    <p class="error-text" x-show="duplicateHint" x-cloak x-text="duplicateHintMessage"></p>

                    @if ($errors->any())
                        <p class="error-text">{{ $errors->first() }}</p>
                    @endif
                    @if (session('status'))
                        <p class="success-text">{{ session('status') }}</p>
                    @endif

                    <div class="search-inline">
                        <button class="primary-button" type="submit">
                            {{ $isEdit ? 'Update Pelanggan' : 'Simpan Pelanggan' }}
                        </button>
                        @if ($isEdit)
                            <a class="secondary-button" href="{{ route('customers.index', $baseQuery) }}">
                                Batal
                            </a>
                        @endif
                    </div>
                </form>
            </div>

            <div class="panel">
                <div class="section-title">
                    <h3>Data Pelanggan</h3>
                    <form class="search-inline" method="GET" action="{{ route('customers.index') }}">
                        <input
                            name="q"
                            type="text"
                            placeholder="Cari nama / nomor HP"
                            value="{{ $q }}"
                        >
                        <button class="secondary-button" type="submit">Cari</button>
                    </form>
                </div>

                <x-data-table
                    :columns="['Nama', 'Nomor HP', 'Alamat', 'Aksi']"
                    :empty="$customers->isEmpty()"
                >
                    @foreach ($customers as $customer)
                        <tr>
                            <td>{{ $customer->name }}</td>
                            <td>{{ $customer->phone }}</td>
                            <td>{{ $customer->address ?: '-' }}</td>
                            <td>
                                <a
                                    class="table-link"
                                    href="{{ route('customers.index', array_merge($baseQuery, ['selected' => $customer->id])) }}"
                                >
                                    Detail
                                </a>
                            </td>
                        </tr>
                    @endforeach
                </x-data-table>

                {{ $customers->links() }}
            </div>
        </div>

        @if ($selectedCustomer)
            <div class="panel">
                <div class="section-title">
                    <div>
                        <p class="eyebrow">Detail Pelanggan</p>
                        <h3>{{ $selectedCustomer->name }}</h3>
                    </div>
                    <a
                        class="secondary-button"
                        href="{{ route('customers.index', array_merge($baseQuery, ['selected' => $selectedCustomer->id])) }}"
                    >
                        Refresh
                    </a>
                </div>

                <dl class="description-list">
                    <dt>Nomor HP</dt>
                    <dd>{{ $selectedCustomer->phone }}</dd>
                    <dt>Alamat</dt>
                    <dd>{{ $selectedCustomer->address ?: '-' }}</dd>
                </dl>

                <h3>Perangkat Milik Pelanggan</h3>
                <x-data-table
                    :columns="['Jenis', 'Merk/Model', 'Serial']"
                    :empty="$selectedCustomer->devices->isEmpty()"
                >
                    @foreach ($selectedCustomer->devices as $device)
                        <tr>
                            <td>{{ $device->device_type }}</td>
                            <td>{{ $device->brand }} {{ $device->model }}</td>
                            <td>{{ $device->serial_number ?: '-' }}</td>
                        </tr>
                    @endforeach
                </x-data-table>

                <h3>Histori Service</h3>
                <x-data-table
                    :columns="['Kode', 'Perangkat', 'Status', 'Tanggal']"
                    :empty="$selectedCustomer->services->isEmpty()"
                >
                    @foreach ($selectedCustomer->services as $service)
                        <tr>
                            <td>
                                {{-- TODO(T07): gunakan route('services.show', $service) setelah rute detail servis dibuat --}}
                                <a class="row-code-link" data-page-slide="push" href="{{ url('/services/' . $service->id) }}">
                                    {{ $service->service_code }}
                                </a>
                            </td>
                            <td>
                                {{ $service->device ? trim($service->device->device_type . ' ' . $service->device->brand . ' ' . $service->device->model) : '-' }}
                            </td>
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
