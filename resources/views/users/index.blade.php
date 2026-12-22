@extends('layouts.app')

@section('title', 'Pengguna')

@php
    $isEdit = $editingUser !== null;
    $selectedRole = (string) old('role', $editingUser?->role->value ?? \App\Enums\Role::TEKNISI->value);
    $selectedActive = (string) old('is_active', $editingUser !== null ? ($editingUser->is_active ? '1' : '0') : '1');
    $currentPage = $users->currentPage();
    $roleLabels = collect($roles)->mapWithKeys(fn (\App\Enums\Role $role): array => [$role->value => $role->label()])->all();
@endphp

@section('content')
    <section class="page-stack">
        <x-breadcrumbs :items="[
            ['label' => 'Dashboard', 'href' => route('dashboard')],
            ['label' => 'Pengguna'],
        ]" />

        <div class="two-column">
            <div class="panel">
                <p class="eyebrow">Kepala Toko</p>
                <h2>{{ $isEdit ? 'Edit Pengguna' : 'Tambah Pengguna' }}</h2>

                <form
                    class="form-grid"
                    method="POST"
                    action="{{ $isEdit ? route('users.update', $editingUser) : route('users.store') }}"
                    x-data="userForm({
                        isEdit: @js($isEdit),
                        originalName: @js($editingUser?->name ?? ''),
                        originalRole: @js($editingUser?->role->value ?? ''),
                        originalActive: @js((bool) ($editingUser?->is_active ?? true)),
                        roleLabels: @js($roleLabels),
                    })"
                    @submit="handleSubmit($event)"
                >
                    @csrf
                    @if ($isEdit)
                        @method('PUT')
                    @endif

                    <input
                        name="name"
                        type="text"
                        placeholder="Nama"
                        value="{{ old('name', $editingUser?->name ?? '') }}"
                        autocomplete="name"
                    >
                    <input
                        name="username"
                        type="text"
                        placeholder="Username"
                        value="{{ old('username', $editingUser?->username ?? '') }}"
                        autocomplete="username"
                    >
                    <select name="role" aria-label="Role pengguna">
                        @foreach ($roles as $role)
                            <option value="{{ $role->value }}" @selected($selectedRole === $role->value)>
                                {{ $role->label() }}
                            </option>
                        @endforeach
                    </select>
                    <select name="is_active" aria-label="Status pengguna">
                        <option value="1" @selected($selectedActive === '1')>Aktif</option>
                        <option value="0" @selected($selectedActive === '0')>Nonaktif</option>
                    </select>
                    <input
                        name="password"
                        type="password"
                        placeholder="{{ $isEdit ? 'Password baru optional' : 'Password awal' }}"
                        autocomplete="new-password"
                    >

                    @if ($errors->any())
                        <p class="error-text">{{ $errors->first() }}</p>
                    @endif
                    @if (session('status'))
                        <p class="success-text">{{ session('status') }}</p>
                    @endif

                    <div class="search-inline">
                        <button class="primary-button" type="submit">
                            {{ $isEdit ? 'Simpan Perubahan' : 'Simpan Pengguna' }}
                        </button>
                        @if ($isEdit)
                            <a
                                class="secondary-button"
                                href="{{ route('users.index', $currentPage > 1 ? ['page' => $currentPage] : []) }}"
                            >
                                Batal
                            </a>
                        @endif
                    </div>
                </form>

                <p class="muted">Password di-hash dan tidak pernah ditampilkan kembali.</p>
            </div>

            <div class="panel">
                <div class="section-title">
                    <div>
                        <p class="eyebrow">Data</p>
                        <h2>Pengguna</h2>
                    </div>
                </div>

                <x-data-table
                    :columns="['Nama', 'Username', 'Role', 'Status', 'Aksi']"
                    :empty="$users->isEmpty()"
                >
                    @foreach ($users as $row)
                        <tr>
                            <td>{{ $row->name }}</td>
                            <td>{{ $row->username }}</td>
                            <td>{{ $row->role->label() }}</td>
                            <td>
                                <x-status-badge
                                    :status="$row->is_active ? 'APPROVED' : 'REJECTED'"
                                    :label="$row->is_active ? 'Aktif' : 'Nonaktif'"
                                />
                            </td>
                            <td>
                                <div class="search-inline">
                                    <a
                                        class="table-link"
                                        href="{{ route('users.index', array_filter([
                                            'page' => $currentPage > 1 ? $currentPage : null,
                                            'edit' => $row->id,
                                        ])) }}"
                                    >
                                        Edit
                                    </a>
                                    @if ($row->is_active)
                                        <form
                                            class="inline-form"
                                            method="POST"
                                            action="{{ route('users.destroy', $row) }}"
                                            x-data="confirmSubmit({
                                                eyebrow: 'Pengguna',
                                                title: 'Hapus pengguna?',
                                                message: @js('Akun ' . $row->name . ' akan dinonaktifkan dan tidak bisa login lagi.'),
                                                confirmLabel: 'Hapus Pengguna',
                                                tone: 'danger',
                                            })"
                                            @submit="handleSubmit($event)"
                                        >
                                            @csrf
                                            @method('DELETE')
                                            @if ($currentPage > 1)
                                                <input type="hidden" name="page" value="{{ $currentPage }}">
                                            @endif
                                            <button class="table-link danger-link" type="submit">Hapus</button>
                                        </form>
                                    @endif
                                </div>
                            </td>
                        </tr>
                    @endforeach
                </x-data-table>

                {{ $users->links() }}
            </div>
        </div>
    </section>
@endsection
