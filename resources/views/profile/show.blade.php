@extends('layouts.app')

@section('title', 'Profil')

@section('content')
    <section class="page-stack compact-page">
        <x-breadcrumbs :items="[
            ['label' => 'Dashboard', 'href' => route('dashboard')],
            ['label' => 'Profil'],
        ]" />

        <div class="page-heading">
            <div>
                <p class="eyebrow">Akun</p>
                <h2>Profil</h2>
            </div>
        </div>

        <div class="two-column profile-grid">
            <div class="panel">
                <h3>Informasi User</h3>
                <dl class="description-list">
                    <dt>Nama</dt>
                    <dd>{{ $user->name }}</dd>
                    <dt>Username</dt>
                    <dd>{{ $user->username }}</dd>
                    <dt>Role</dt>
                    <dd>{{ $user->role->label() }}</dd>
                </dl>
            </div>

            <div class="panel">
                <h3>Ubah Kata Sandi</h3>
                <form class="form-grid" method="POST" action="{{ route('profile.password.update') }}">
                    @csrf
                    <input
                        name="current_password"
                        type="password"
                        placeholder="Kata sandi saat ini"
                        autocomplete="current-password"
                        required
                    >
                    <input
                        name="new_password"
                        type="password"
                        placeholder="Kata sandi baru"
                        autocomplete="new-password"
                        required
                    >
                    <input
                        name="new_password_confirmation"
                        type="password"
                        placeholder="Konfirmasi kata sandi baru"
                        autocomplete="new-password"
                        required
                    >
                    @if ($errors->any())
                        <p class="error-text">{{ $errors->first() }}</p>
                    @endif
                    @if (session('status'))
                        <p class="success-text">{{ session('status') }}</p>
                    @endif
                    <button class="primary-button" type="submit">Simpan Kata Sandi</button>
                </form>
            </div>
        </div>
    </section>
@endsection
