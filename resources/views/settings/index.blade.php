@extends('layouts.app')

@section('title', 'Pengaturan')

@php
    $isOpen = $connection['state'] === 'open';
    $isConnectingOrQr = in_array($connection['state'], ['connecting', 'qr'], true);
    $canConnect = $enabled && $connection['state'] === 'closed';
    $canDisconnect = $enabled && ($isOpen || $isConnectingOrQr || $connection['profileMismatch']);
    $testNumberValue = old('test_number', $settings->test_number ? '+'.$settings->test_number : '');
@endphp

@section('content')
    <section
        class="page-stack"
        x-data="waSettingsPanel({
            enabled: @js($enabled),
            statusUrl: @js(route('settings.whatsapp.status')),
            initialState: @js($connection['state']),
            initialLabel: @js($connection['label']),
            initialTone: @js($connection['tone']),
            initialMessage: @js($connection['message']),
            initialQrSvg: @js($connection['qrSvg']),
            initialLinkedPhone: @js($connection['linkedPhoneFormatted']),
            initialConnectedSince: @js($connection['connectedSince']),
            initialCounts: @js($counts),
        })"
    >
        <x-breadcrumbs :items="[
            ['label' => 'Dashboard', 'href' => route('dashboard')],
            ['label' => 'Pengaturan'],
        ]" />

        <div class="page-heading">
            <div>
                <p class="eyebrow">Manajemen</p>
                <h2>Pengaturan</h2>
            </div>
        </div>

        @if (session('status'))
            <p class="success-text" role="status">{{ session('status') }}</p>
        @endif

        @if ($errors->wa_connection->any())
            <p class="error-text" role="alert">{{ $errors->wa_connection->first() }}</p>
        @endif

        @if ($errors->wa_settings->any())
            <p class="error-text" role="alert">{{ $errors->wa_settings->first() }}</p>
        @endif

        @if ($errors->wa_test->any())
            <p class="error-text" role="alert">{{ $errors->wa_test->first() }}</p>
        @endif

        @if ($errors->wa_outbox->any())
            <p class="error-text" role="alert">{{ $errors->wa_outbox->first() }}</p>
        @endif

        <div class="wa-settings-grid">
            <div class="panel wa-panel">
                <div class="wa-panel-head">
                    <div>
                        <p class="eyebrow">WhatsApp Otomatis</p>
                        <h3>Koneksi</h3>
                    </div>
                    <span
                        class="wa-pill is-{{ $connection['tone'] }}"
                        :class="'wa-pill is-' + waConnTone"
                    >
                        <x-icon name="MessageCircle" :size="13" />
                        <span x-text="waConnLabel">{{ $connection['label'] }}</span>
                    </span>
                </div>

                <dl class="description-list wa-dl">
                    <dt>Nomor toko (profil usaha)</dt>
                    <dd>
                        @if ($connection['profilePhone'] !== '')
                            {{ $connection['profilePhoneFormatted'] }}
                        @else
                            <span class="error-text">Belum diisi di profil usaha</span>
                        @endif
                    </dd>
                    @if ($connection['linkedPhone'])
                        <dt>Nomor tertaut</dt>
                        <dd x-text="waLinkedPhone">{{ $connection['linkedPhoneFormatted'] }}</dd>
                    @endif
                    <template x-if="waConnectedSince">
                        <div class="wa-dl-pair">
                            <dt>Terhubung sejak</dt>
                            <dd x-text="waConnectedSince">{{ $connection['connectedSince'] }}</dd>
                        </div>
                    </template>
                </dl>

                @if (! $enabled)
                    <div class="wa-alert">
                        <strong>WhatsApp otomatis sedang nonaktif.</strong>
                        Pesan tiket tetap dapat dicatat di antrean tanpa dikirim, dan tombol buka WhatsApp manual (<code>wa.me</code>) selalu tersedia di Detail Tiket.
                        <ol class="wa-setup-steps">
                            <li>Atur <code>WHATSAPP_ENABLED=true</code> dan <code>WHATSAPP_SIDECAR_TOKEN</code> di <code>.env</code>.</li>
                            <li>Jalankan sidecar Node di <code>sidecar/wa/</code> dengan token yang sama.</li>
                            <li>Jalankan scheduler Laravel atau <code>php artisan wa:dispatch</code> untuk mengirim antrean.</li>
                        </ol>
                    </div>
                @else
                    @if ($connection['profileMismatch'])
                        <p class="wa-alert is-warn">
                            Nomor di profil usaha ({{ $connection['profilePhoneFormatted'] }}) tidak sama dengan nomor yang tertaut ({{ $connection['linkedPhoneFormatted'] }}). Putuskan lalu hubungkan ulang.
                        </p>
                    @endif

                    <p
                        class="wa-alert"
                        x-show="waConnMessage"
                        x-text="waConnMessage"
                        @if (! $connection['message']) x-cloak @endif
                    >{{ $connection['message'] }}</p>

                    <div
                        class="wa-pairing"
                        x-show="waConnState === 'qr' && waQrSvg"
                        @if (! ($connection['state'] === 'qr' && $connection['qrSvg'])) x-cloak @endif
                    >
                        <span>QR Penautan WhatsApp</span>
                        <div class="wa-qr-box" x-html="waQrSvg">{!! $connection['qrSvg'] !!}</div>
                        <ol>
                            <li>Buka WhatsApp di HP nomor toko.</li>
                            <li>Ketuk <b>Perangkat tertaut</b> &rarr; <b>Tautkan perangkat</b>, lalu pindai QR di atas.</li>
                        </ol>
                    </div>

                    <div class="search-inline form-actions wa-actions">
                        @if ($canConnect)
                            <form action="{{ route('settings.whatsapp.connect') }}" method="POST">
                                @csrf
                                <button class="primary-button icon-button" type="submit">
                                    <x-icon name="Link2" :size="15" />
                                    Hubungkan
                                </button>
                            </form>
                        @endif

                        @if ($canDisconnect)
                            <form
                                action="{{ route('settings.whatsapp.disconnect') }}"
                                method="POST"
                                x-data="confirmSubmit({
                                    eyebrow: 'WhatsApp',
                                    title: 'Putuskan WhatsApp?',
                                    message: 'Perangkat tertaut akan dikeluarkan dari WhatsApp toko dan sesi dihapus dari server. Pesan otomatis berhenti sampai ditautkan ulang.',
                                    confirmLabel: 'Ya, Putuskan',
                                    tone: 'danger',
                                })"
                                @submit.prevent="ask($event)"
                            >
                                @csrf
                                <button class="danger-button icon-button" type="submit">
                                    <x-icon name="Unplug" :size="15" />
                                    {{ $isOpen ? 'Putuskan' : 'Batalkan' }}
                                </button>
                            </form>
                        @endif
                    </div>
                @endif

                <p class="muted wa-hint">
                    Nomor diambil dari profil usaha. Penautan cukup sekali; semua admin di perangkat mana pun memakai koneksi ini.
                </p>
            </div>

            <div class="panel wa-panel">
                <div class="wa-panel-head">
                    <div>
                        <p class="eyebrow">WhatsApp Otomatis</p>
                        <h3>Pengiriman</h3>
                    </div>
                </div>

                <form
                    action="{{ route('settings.whatsapp.update') }}"
                    class="wa-switches"
                    method="POST"
                    x-data="waDeliveryForm({
                        initialAutoSend: @js((bool) old('auto_send', $settings->auto_send)),
                        initialTestMode: @js((bool) old('test_mode', $settings->test_mode)),
                    })"
                    @submit.prevent="handleSubmit($event)"
                >
                    @csrf
                    @method('PUT')

                    <label class="wa-switch">
                        <input name="auto_send" type="hidden" value="0">
                        <input
                            name="auto_send"
                            type="checkbox"
                            value="1"
                            x-model="autoSend"
                            @checked((bool) old('auto_send', $settings->auto_send))
                        >
                        <span>
                            <b>Kirim otomatis</b>
                            <small>Kirim pesan Terima tiket, Siap diambil, dan Serah terima untuk tiket yang mengaktifkan notifikasi WA.</small>
                        </span>
                    </label>

                    <label class="wa-switch">
                        <input name="test_mode" type="hidden" value="0">
                        <input
                            name="test_mode"
                            type="checkbox"
                            value="1"
                            x-model="testMode"
                            @checked((bool) old('test_mode', $settings->test_mode))
                        >
                        <span>
                            <b>Mode uji</b>
                            <small>Semua pesan dialihkan ke nomor uji, bukan ke pelanggan.</small>
                        </span>
                    </label>

                    <div class="wa-test-number">
                        <label>
                            Nomor uji
                            <input
                                inputmode="tel"
                                maxlength="30"
                                name="test_number"
                                placeholder="08xx..."
                                type="text"
                                value="{{ $testNumberValue }}"
                            >
                        </label>
                        <button class="primary-button" type="submit">Simpan</button>
                    </div>

                    @if ($settings->auto_send && ! $settings->test_mode)
                        <p class="wa-alert">Mode uji mati: pesan dikirim langsung ke nomor pelanggan pada tiket baru.</p>
                    @endif
                </form>

                <p class="muted wa-hint">
                    Pesan otomatis: <b>Terima tiket</b>, <b>Siap diambil</b>, dan <b>Serah terima + ajakan ulasan</b>. Pesan opsional: <b>Pesan konfirmasi</b> di Detail Tiket.
                </p>

                <dl class="description-list wa-dl wa-profile-fields">
                    <dt>Jam operasional</dt>
                    <dd>
                        @if ($profile['hours'] !== '')
                            {{ $profile['hours'] }}
                        @else
                            <span class="muted">Kosong, kalimat dihilangkan</span>
                        @endif
                    </dd>
                    <dt>Link lokasi</dt>
                    <dd>
                        @if ($profile['mapsUrl'] !== '')
                            <a href="{{ $profile['mapsUrl'] }}" rel="noopener noreferrer" target="_blank">Buka peta</a>
                        @else
                            <span class="muted">Kosong, kalimat dihilangkan</span>
                        @endif
                    </dd>
                    <dt>Garansi servis</dt>
                    <dd>
                        @if ($profile['warranty'] !== '')
                            {{ $profile['warranty'] }}
                        @else
                            <span class="muted">Kosong, kalimat dihilangkan</span>
                        @endif
                    </dd>
                </dl>

                <form action="{{ route('settings.whatsapp.test') }}" class="wa-test-send" method="POST">
                    @csrf
                    <label>
                        Kirim pesan uji ke
                        <input
                            inputmode="tel"
                            maxlength="30"
                            name="phone"
                            placeholder="08xx..."
                            required
                            type="text"
                            value="{{ old('phone') }}"
                        >
                    </label>
                    <button
                        class="secondary-button icon-button"
                        type="submit"
                        @disabled(! $enabled || ! $isOpen)
                    >
                        <x-icon name="Send" :size="15" />
                        Kirim Uji
                    </button>
                </form>
            </div>
        </div>

        <div class="panel">
            <div class="wa-panel-head">
                <div>
                    <p class="eyebrow">WhatsApp Otomatis</p>
                    <h3>Antrean Pesan Terbaru</h3>
                </div>
                <div class="wa-counts">
                    <span>Antre <strong x-text="waCounts.PENDING">{{ $counts['PENDING'] }}</strong></span>
                    <span>Terkirim <strong x-text="waCounts.SENT">{{ $counts['SENT'] }}</strong></span>
                    <span>Gagal <strong x-text="waCounts.FAILED">{{ $counts['FAILED'] }}</strong></span>
                    <a aria-label="Muat ulang" class="icon-button secondary-button" href="{{ route('settings.index') }}">
                        <x-icon name="RefreshCw" :size="14" />
                    </a>
                </div>
            </div>

            @if (count($messages) > 0)
                <div class="table-wrap">
                    <table class="data-table">
                        <thead>
                            <tr>
                                <th>Event</th>
                                <th>Penerima</th>
                                <th>Status</th>
                                <th>Percobaan</th>
                                <th>Galat</th>
                                <th>Waktu</th>
                                <th>Aksi</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($messages as $message)
                                @php
                                    $pillTone = match ($message['status']) {
                                        'SENT' => 'ok',
                                        'FAILED' => 'warn',
                                        default => 'busy',
                                    };
                                @endphp
                                <tr>
                                    <td>
                                        <strong>{{ $message['eventLabel'] }}</strong>
                                        @if ($message['serviceCode'])
                                            <div class="muted">
                                                <a class="table-link" data-page-slide="push" href="{{ route('services.show', $message['serviceId']) }}">
                                                    {{ $message['serviceCode'] }}
                                                </a>
                                            </div>
                                        @endif
                                        @if ($message['text'])
                                            <details class="wa-outbox-preview">
                                                <summary>Lihat isi pesan</summary>
                                                <pre>{{ $message['text'] }}</pre>
                                            </details>
                                        @endif
                                    </td>
                                    <td>
                                        <div>{{ $message['recipientName'] ?: '-' }}</div>
                                        <small class="muted">{{ $message['recipientPhoneFormatted'] }}</small>
                                        @if ($message['sentTo'] && $message['sentTo'] !== $message['recipientPhone'])
                                            <div class="muted">Dialihkan ke {{ $message['sentToFormatted'] }}</div>
                                        @endif
                                    </td>
                                    <td>
                                        <span class="wa-pill is-{{ $pillTone }}">{{ $message['statusLabel'] }}</span>
                                    </td>
                                    <td>{{ $message['attempts'] }}</td>
                                    <td>
                                        @if ($message['lastError'])
                                            <span class="error-text">{{ $message['lastError'] }}</span>
                                        @else
                                            <span class="muted">-</span>
                                        @endif
                                    </td>
                                    <td>{{ $message['timeText'] }}</td>
                                    <td>
                                        @if ($message['status'] === 'FAILED')
                                            <form action="{{ $message['retryUrl'] }}" method="POST">
                                                @csrf
                                                <input name="redirect" type="hidden" value="settings">
                                                <button class="secondary-button icon-button" type="submit">
                                                    <x-icon name="RefreshCw" :size="14" />
                                                    Coba lagi
                                                </button>
                                            </form>
                                        @else
                                            <span class="muted">-</span>
                                        @endif
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @else
                <p class="muted">Belum ada pesan di antrean.</p>
            @endif
        </div>
    </section>
@endsection
