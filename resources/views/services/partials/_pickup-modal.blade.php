@php
    use App\Support\BackUrl;

    $modalBaseParams = ['service' => $service];
    if ($backUrl !== BackUrl::DEFAULT_SERVICES_PATH) {
        $modalBaseParams['back'] = $backUrl;
    }

    $closePickupUrl = route('services.show', $modalBaseParams);
    $hasPickupError = $errors->pickup->any();
    $pickupError = $hasPickupError ? $errors->pickup->first() : '';
    $initialPickupNote = $hasPickupError ? (string) old('note', '') : '';
@endphp

<x-modal
    id="pickup-modal"
    name="pickup-modal"
    title="Serahkan Perangkat"
    eyebrow="Admin Service"
    size="activity-modal"
    :open="$openPickupModal"
    :close-href="$closePickupUrl"
>
    <form
        class="form-grid compact-form activity-upload-form"
        method="POST"
        action="{{ route('services.pickup', $service) }}"
        enctype="multipart/form-data"
        x-data="pickupDeviceForm({
            serviceCode: @js($service->service_code),
            note: @js($initialPickupNote),
            initialError: @js($pickupError),
        })"
        @submit="handleSubmit($event)"
    >
        @csrf
        @if ($backUrl !== BackUrl::DEFAULT_SERVICES_PATH)
            <input type="hidden" name="back" value="{{ $backUrl }}">
        @endif

        <p class="muted">Unggah bukti penyerahan sebelum tiket ditutup sebagai Diambil.</p>

        <label>Catatan Penyerahan
            <textarea
                data-autofocus
                name="note"
                placeholder="Catatan optional"
                x-model="note"
                @input="clearError()"
            >{{ $initialPickupNote }}</textarea>
        </label>

        <x-photo-uploader
            id-prefix="handover-photo"
            label="Foto Bukti Penyerahan *"
            meta-text="JPG, PNG, WebP · maksimal 5 MB per foto"
            @photos-changed="onPhotosChanged($event.detail.files)"
        />

        <p
            class="error-text"
            role="alert"
            @if ($pickupError === '') x-cloak @endif
            x-show="errorText !== ''"
            x-text="errorText"
        >{{ $pickupError }}</p>

        <div class="search-inline form-actions">
            <a
                class="secondary-button"
                href="{{ $closePickupUrl }}"
                @click.prevent="$dispatch('close-modal', 'pickup-modal')"
            >Batal</a>
            <button class="primary-button" type="submit">Konfirmasi Penyerahan</button>
        </div>
    </form>
</x-modal>
