@extends('layouts.guest')

@section('title', 'Masuk')

@php
    $businessName = $business['name'] ?? config('business.name', 'E-Service TPWF');
    $initialError = $errors->first() ?: (string) session('error', '');
@endphp

@section('content')
    <form
        class="login-card"
        method="POST"
        action="{{ route('login.store') }}"
        x-data="loginForm({
            action: @js(route('login.store')),
            initialUsername: @js(old('username', '')),
            initialError: @js($initialError),
            sessionNotice: @js($sessionNotice ?? ''),
        })"
        @submit.prevent="submit()"
    >
        @csrf

        <div class="login-brand">
            <img alt="Logo {{ $businessName }}" class="login-brand-mark" src="{{ asset('images/brand-mark.svg') }}">
            <strong class="login-business-name">{{ $businessName }}</strong>
        </div>

        <h1 class="login-title">Masuk</h1>

        <label>
            Username
            <input
                name="username"
                type="text"
                autocomplete="username"
                x-model="username"
                value="{{ old('username') }}"
            >
        </label>

        <label>
            Password
            <span class="password-field">
                <input
                    x-ref="passwordInput"
                    name="password"
                    type="password"
                    :type="showPassword ? 'text' : 'password'"
                    autocomplete="current-password"
                    x-model="password"
                >
                <button
                    aria-label="Lihat password"
                    :aria-label="showPassword ? 'Sembunyikan password' : 'Lihat password'"
                    class="password-toggle"
                    type="button"
                    @click="showPassword = !showPassword"
                >
                    <span x-show="!showPassword"><x-icon name="Eye" :size="18" /></span>
                    <span x-show="showPassword" x-cloak><x-icon name="EyeOff" :size="18" /></span>
                </button>
            </span>
        </label>

        @if ($sessionNotice && ! $initialError)
            <p class="login-session-notice" role="status" x-show="sessionNotice && !error" x-text="sessionNotice">{{ $sessionNotice }}</p>
        @else
            <p class="login-session-notice" role="status" x-show="sessionNotice && !error" x-cloak x-text="sessionNotice"></p>
        @endif

        <p class="error-text" x-show="error" @if (! $initialError) x-cloak @endif x-text="error">{{ $initialError }}</p>

        <button class="primary-button" :disabled="loading" type="submit" x-text="loading ? 'Memproses...' : 'Login'">
            Login
        </button>

        <dialog
            x-ref="takeoverDialog"
            aria-describedby="session-takeover-desc"
            aria-labelledby="session-takeover-title"
            class="modal-layer"
            tabindex="-1"
            @cancel.prevent="cancelTakeover()"
        >
            <div class="intake-modal-backdrop" @mousedown.self="cancelTakeover()">
                <section
                    aria-describedby="session-takeover-desc"
                    aria-labelledby="session-takeover-title"
                    aria-modal="true"
                    class="intake-modal session-takeover-modal"
                    role="dialog"
                >
                    <header class="intake-modal-header">
                        <div>
                            <p class="eyebrow">Keamanan Akun</p>
                            <h2 id="session-takeover-title">Anda sedang login di perangkat lain</h2>
                        </div>
                        <button
                            aria-label="Batal dan kembali ke login"
                            class="intake-modal-close"
                            :disabled="loading"
                            @click="cancelTakeover()"
                            type="button"
                        >
                            <x-icon name="X" :size="18" />
                        </button>
                    </header>

                    <div class="session-takeover-body">
                        <span aria-hidden="true" class="session-takeover-icon">
                            <x-icon name="AlertTriangle" :size="22" />
                        </span>
                        <p id="session-takeover-desc">
                            Akun <strong x-text="username"></strong> masih aktif di perangkat atau browser lain<template x-if="lastSeenText"><span> (aktivitas terakhir <time :datetime="activeElsewhere?.lastSeenAt || ''" x-text="lastSeenText"></time>)</span></template>.
                            Jika dilanjutkan, sesi di perangkat tersebut akan otomatis keluar.
                        </p>
                    </div>

                    <p class="session-takeover-hint">
                        Bukan Anda yang login di perangkat lain? Lanjutkan, lalu segera ganti kata sandi di menu Profil.
                    </p>

                    <div class="search-inline form-actions session-takeover-actions">
                        <button
                            class="secondary-button"
                            :disabled="loading"
                            @click="cancelTakeover()"
                            type="button"
                        >
                            Batal, kembali ke login
                        </button>
                        <button
                            class="primary-button icon-button"
                            data-autofocus
                            :disabled="loading"
                            @click="login(true)"
                            type="button"
                        >
                            <x-icon name="LogIn" :size="16" />
                            <span x-text="loading ? 'Memproses...' : 'Lanjutkan & keluarkan perangkat lain'">Lanjutkan &amp; keluarkan perangkat lain</span>
                        </button>
                    </div>
                </section>
            </div>
        </dialog>
    </form>
@endsection
