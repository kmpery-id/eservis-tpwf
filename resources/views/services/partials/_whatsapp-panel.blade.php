@php
    use App\Enums\WaOutboxStatus;
    use App\Services\WhatsApp\WaTemplates;
    use App\Support\Format;

    $backInput = $backUrl !== \App\Support\BackUrl::DEFAULT_SERVICES_PATH ? $backUrl : '';
@endphp

<x-collapsible-section
    id="whatsapp-messages-panel"
    meta="Otomatis &amp; opsional"
    title="Pesan WhatsApp"
    :open="$errors->wa_ticket->any()"
>
    <div class="wa-ticket">
        @if ($errors->wa_ticket->any())
            <p class="error-text" role="alert">{{ $errors->wa_ticket->first() }}</p>
        @endif

        @if (! $service->wa_notify)
            <p class="muted">
                Tiket dibuat sebelum fitur WhatsApp otomatis aktif, jadi pesan otomatis tidak dikirim. Gunakan tombol WhatsApp manual.
            </p>
        @else
            @if (! $waEnabled)
                <p class="wa-alert">
                    WhatsApp otomatis sedang nonaktif di server (<code>WHATSAPP_ENABLED=false</code>). Pesan di antrean tidak dikirim otomatis; gunakan tombol WhatsApp manual.
                </p>
            @elseif (! $waSettings?->auto_send)
                <p class="wa-alert">Kirim otomatis sedang nonaktif di Pengaturan.</p>
            @endif

            @if ($waSettings?->auto_send && $waSettings->test_mode)
                <p class="wa-alert">Mode uji aktif: pesan dialihkan ke nomor uji, bukan ke pelanggan.</p>
            @endif

            @if ($waEnabled && $waSettings?->auto_send && ! $waConnected)
                <p class="wa-alert is-warn">WhatsApp toko belum terhubung; pesan menunggu di antrean.</p>
            @endif

            @if ($waMessages->isNotEmpty())
                <ul class="wa-message-list is-compact">
                    @foreach ($waMessages as $waRow)
                        @php
                            $rowTone = match ($waRow->status) {
                                WaOutboxStatus::SENT => 'ok',
                                WaOutboxStatus::FAILED => 'warn',
                                default => 'busy',
                            };
                        @endphp
                        <li>
                            <div class="wa-message-row is-static">
                                <span class="wa-pill is-{{ $rowTone }}">{{ $waRow->status->label() }}</span>
                                <span class="wa-message-main">
                                    <b>{{ $waRow->event_type->label() }}</b>
                                    <small>
                                        @if ($waRow->sent_to)
                                            Ke {{ WaTemplates::formatPhone($waRow->sent_to) }}
                                        @else
                                            {{ WaTemplates::formatPhone($waRow->recipient_phone) }}
                                        @endif
                                    </small>
                                </span>
                                <span class="wa-message-time">{{ Format::shortDateText($waRow->sent_at ?? $waRow->created_at) }}</span>
                                @if ($waRow->status === WaOutboxStatus::FAILED && $canOperate)
                                    <form action="{{ route('whatsapp.outbox.retry', $waRow) }}" method="POST">
                                        @csrf
                                        @if ($backInput !== '')
                                            <input name="back" type="hidden" value="{{ $backInput }}">
                                        @endif
                                        <button aria-label="Coba lagi" class="icon-button secondary-button" title="Coba lagi" type="submit">
                                            <x-icon name="RefreshCw" :size="14" />
                                        </button>
                                    </form>
                                @else
                                    <span></span>
                                @endif
                            </div>
                            @if ($waRow->last_error)
                                <p class="wa-message-error">{{ $waRow->last_error }}</p>
                            @endif
                        </li>
                    @endforeach
                </ul>
            @elseif (count($waMissingEvents) === 0)
                <p class="muted">Belum ada pesan otomatis untuk tiket ini.</p>
            @endif

            @if (count($waMissingEvents) > 0)
                <ul class="wa-message-list is-compact">
                    @foreach ($waMissingEvents as $missingItem)
                        <li>
                            <div class="wa-message-row is-static">
                                <span class="wa-pill">Tidak terkirim</span>
                                <span class="wa-message-main">
                                    <b>{{ $missingItem['label'] }}</b>
                                    <small>Tidak masuk antrean karena saat itu kirim otomatis nonaktif.</small>
                                </span>
                                <span></span>
                                @if ($canOperate)
                                    <form action="{{ route('services.whatsapp.send', $service) }}" method="POST">
                                        @csrf
                                        <input name="event" type="hidden" value="{{ $missingItem['event']->value }}">
                                        @if ($backInput !== '')
                                            <input name="back" type="hidden" value="{{ $backInput }}">
                                        @endif
                                        <button class="secondary-button icon-button" type="submit">
                                            <x-icon name="Send" :size="14" />
                                            Kirim sekarang
                                        </button>
                                    </form>
                                @else
                                    <span></span>
                                @endif
                            </div>
                        </li>
                    @endforeach
                </ul>
            @endif
        @endif
    </div>
</x-collapsible-section>
