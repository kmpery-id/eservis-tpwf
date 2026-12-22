@php
    use App\Support\BackUrl;

    $modalBaseParams = ['service' => $service];
    if ($backUrl !== BackUrl::DEFAULT_SERVICES_PATH) {
        $modalBaseParams['back'] = $backUrl;
    }

    $closeActivityUrl = route('services.show', $modalBaseParams);
    $hasActivityError = $errors->activity->any();
    $activityError = $hasActivityError ? $errors->activity->first() : '';

    $initialActivityNote = $hasActivityError ? (string) old('note', '') : '';
    $initialActivityDuration = $hasActivityError ? (string) old('duration_amount', '') : '';
    $initialActivityUnit = $hasActivityError ? (string) old('duration_unit', 'HOUR') : 'HOUR';
    if (! in_array($initialActivityUnit, ['MINUTE', 'HOUR', 'DAY'], true)) {
        $initialActivityUnit = 'HOUR';
    }
@endphp

<x-modal
    id="activity-modal"
    name="activity-modal"
    :title="$isClaimTicket ? 'Tambah Aktivitas Claim' : 'Tambah Aktivitas Pengerjaan'"
    :eyebrow="$isClaimTicket ? 'Claim Garansi' : 'Teknisi'"
    size="activity-modal"
    :open="$openActivityModal"
    :close-href="$closeActivityUrl"
>
    <form
        class="form-grid compact-form activity-upload-form"
        method="POST"
        action="{{ route('services.activities.store', $service) }}"
        enctype="multipart/form-data"
        x-data="workActivityForm({
            note: @js($initialActivityNote),
            durationAmount: @js($initialActivityDuration),
            durationUnit: @js($initialActivityUnit),
            initialError: @js($activityError),
        })"
        @submit="handleSubmit($event)"
    >
        @csrf
        @if ($backUrl !== BackUrl::DEFAULT_SERVICES_PATH)
            <input type="hidden" name="back" value="{{ $backUrl }}">
        @endif

        <label>Catatan Aktivitas *
            <textarea
                data-autofocus
                name="note"
                required
                minlength="3"
                placeholder="Contoh: Membersihkan kipas dan mengganti thermal paste"
                x-model="note"
                @input="clearError()"
            >{{ $initialActivityNote }}</textarea>
        </label>

        <div class="activity-duration-row">
            <label>Durasi Pengerjaan *
                <input
                    inputmode="numeric"
                    min="1"
                    max="10000"
                    required
                    type="number"
                    name="duration_amount"
                    placeholder="Contoh: 2"
                    value="{{ $initialActivityDuration }}"
                    x-model="durationAmount"
                    @input="clearError()"
                >
            </label>

            <label>Satuan *
                <select
                    aria-label="Satuan durasi pengerjaan"
                    name="duration_unit"
                    x-model="durationUnit"
                    @change="clearError()"
                >
                    <option value="MINUTE" @selected($initialActivityUnit === 'MINUTE')>Menit</option>
                    <option value="HOUR" @selected($initialActivityUnit === 'HOUR')>Jam</option>
                    <option value="DAY" @selected($initialActivityUnit === 'DAY')>Hari</option>
                </select>
            </label>
        </div>

        <x-photo-uploader
            id-prefix="work-activity-photo"
            label="Foto Aktivitas *"
            meta-text="JPG, PNG, WebP · maksimal 5 MB per foto"
            @photos-changed="onPhotosChanged($event.detail.files)"
        />

        <p
            class="error-text"
            role="alert"
            @if ($activityError === '') x-cloak @endif
            x-show="errorText !== ''"
            x-text="errorText"
        >{{ $activityError }}</p>

        <div class="search-inline form-actions">
            <a
                class="secondary-button"
                href="{{ $closeActivityUrl }}"
                @click.prevent="$dispatch('close-modal', 'activity-modal')"
            >Batal</a>
            <button class="primary-button" type="submit">Simpan Aktivitas</button>
        </div>
    </form>
</x-modal>
