@php
    use App\Enums\WaOutboxStatus;
    use App\Services\WhatsApp\WaTemplates;
    use App\Support\Format;

    $backInput = $backUrl !== \App\Support\BackUrl::DEFAULT_SERVICES_PATH ? $backUrl : '';
    $initialContactText = old('text', $waContactTemplate);
    $canSendViaService = $canOperate && $waEnabled && $waConnected;
    $customerPhoneFormatted = WaTemplates::formatPhone($waCustomerPhone);
    $recentContactMessages = $waContactMessages->slice(-3)->reverse()->values();
@endphp

<x-anchor-bubble
    eyebrow="WhatsApp"
    id="wa-contact-modal"
    name="wa-contact-modal"
    title="Pesan Konfirmasi Pelanggan"
    tone="wa"
    :max-width="560"
    panel-class="wa-bubble"
    body-class="wa-bubble-body"
    pill-icon="MessageCircle"
    pill-label="WhatsApp"
    pill-class="whatsapp-button icon-button"
    close-label="Tutup pesan konfirmasi"
    :open="$openWaContactModal"
>
    <div
        class="wa-contact"
        x-data="waContactPanel({
            initialText: @js($initialContactText),
            defaultTemplate: @js($waContactTemplate),
            phone: @js($waCustomerPhone),
            customerName: @js((string) ($service->customer?->name ?? '')),
            customerPhoneFormatted: @js($customerPhoneFormatted),
            testMode: @js((bool) ($waSettings?->test_mode ?? true)),
        })"
    >
        <div class="wa-contact-head">
            <div>
                <p class="muted">Opsional &middot; isi mengikuti status tiket dan bisa diedit sebelum dikirim.</p>
            </div>
            <button
                class="secondary-button icon-button"
                type="button"
                x-cloak
                x-show="isDirty"
                @click="resetTemplate()"
            >
                <x-icon name="RotateCcw" :size="14" />
                Kembalikan template
            </button>
        </div>

        @if ($errors->wa_contact->any())
            <p class="error-text" role="alert">{{ $errors->wa_contact->first() }}</p>
        @endif

        <form
            action="{{ route('services.whatsapp.contact', $service) }}"
            class="wa-contact"
            method="POST"
            @submit.prevent="confirmSend($event)"
        >
            @csrf
            @if ($backInput !== '')
                <input name="back" type="hidden" value="{{ $backInput }}">
            @endif

            <textarea
                aria-label="Isi pesan konfirmasi"
                class="wa-contact-text"
                maxlength="4000"
                name="text"
                x-model="contactText"
            >{{ $initialContactText }}</textarea>

            <div class="wa-contact-actions">
                <small class="muted">
                    <span x-text="contactText.length">{{ mb_strlen($initialContactText) }}</span>/4000
                    @if ($waSettings?->test_mode)
                        &middot; Mode uji: dialihkan ke nomor uji
                    @endif
                </small>
                <div class="search-inline">
                    <a
                        class="whatsapp-button icon-button"
                        href="{{ $waMeUrl }}"
                        :href="waMeHref"
                        rel="noopener noreferrer"
                        target="_blank"
                    >
                        <x-icon name="ExternalLink" :size="14" />
                        Buka di WhatsApp
                    </a>
                    @if ($canSendViaService)
                        <button
                            class="primary-button icon-button"
                            type="submit"
                            :disabled="contactText.trim().length < 5"
                        >
                            <x-icon name="Send" :size="14" />
                            Kirim via E-Service
                        </button>
                    @endif
                </div>
            </div>
        </form>

        @if (! $waEnabled)
            <p class="muted wa-hint">
                WhatsApp otomatis nonaktif di server. Gunakan tombol <b>Buka di WhatsApp</b> untuk mengirim manual.
            </p>
        @elseif (! $waConnected)
            <p class="wa-alert is-warn">
                WhatsApp toko belum terhubung. Gunakan tombol <b>Buka di WhatsApp</b> atau hubungkan di halaman Pengaturan.
            </p>
        @endif

        @if ($recentContactMessages->isNotEmpty())
            <ul class="wa-message-list is-compact">
                @foreach ($recentContactMessages as $msg)
                    @php
                        $tone = match ($msg->status) {
                            WaOutboxStatus::SENT => 'ok',
                            WaOutboxStatus::FAILED => 'warn',
                            default => 'busy',
                        };
                    @endphp
                    <li>
                        <div class="wa-message-row is-static">
                            <span class="wa-pill is-{{ $tone }}">{{ $msg->status->label() }}</span>
                            <span class="wa-message-main">
                                <b>Pesan konfirmasi</b>
                                <small>
                                    @if ($msg->sent_to)
                                        Ke {{ WaTemplates::formatPhone($msg->sent_to) }}
                                    @else
                                        {{ WaTemplates::formatPhone($msg->recipient_phone) }}
                                    @endif
                                </small>
                            </span>
                            <span class="wa-message-time">{{ Format::shortDateText($msg->sent_at ?? $msg->created_at) }}</span>
                            <span></span>
                        </div>
                        @if ($msg->last_error)
                            <p class="wa-message-error">{{ $msg->last_error }}</p>
                        @endif
                    </li>
                @endforeach
            </ul>
        @endif
    </div>
</x-anchor-bubble>
