<x-modal
    id="tracking-qr-modal"
    name="tracking-qr-modal"
    title="QR Tracking Pelanggan"
    :eyebrow="$service->service_code"
    size="compact-modal"
>
    <div
        class="tracking-qr-modal-content"
        x-data="qrLinkCopy({ url: @js($trackingUrl) })"
    >
        @if ($trackingQrSvg !== null)
            <div class="tracking-qr-box">
                {!! $trackingQrSvg !!}
            </div>
        @endif

        <p class="muted">Pindai QR atau bagikan tautan ini agar pelanggan dapat memantau progres, memberi keputusan pengajuan biaya, dan mengirim ulasan.</p>

        <div class="tracking-qr-url-box">
            <a
                class="receipt-tracking-url"
                href="{{ $trackingUrl }}"
                rel="noopener noreferrer"
                target="_blank"
            >{{ $trackingUrl }}</a>
        </div>

        <div class="tracking-qr-actions">
            <button
                class="secondary-button icon-button"
                data-autofocus
                type="button"
                @click="copyUrl()"
            >
                <x-icon name="Link2" :size="15" />
                <span x-text="copied ? 'Tautan Disalin' : 'Salin Tautan'">Salin Tautan</span>
            </button>
            <a
                class="primary-button icon-button"
                href="{{ $trackingUrl }}"
                rel="noopener noreferrer"
                target="_blank"
            >
                <x-icon name="ExternalLink" :size="15" />
                Buka Tracking
            </a>
        </div>
    </div>
</x-modal>
