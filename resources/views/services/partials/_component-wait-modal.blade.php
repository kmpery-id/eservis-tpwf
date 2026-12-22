@php
    use App\Enums\ServiceStatus;
    use App\Support\ActorLabel;
    use App\Support\BackUrl;

    $modalBaseParams = ['service' => $service];
    if ($backUrl !== BackUrl::DEFAULT_SERVICES_PATH) {
        $modalBaseParams['back'] = $backUrl;
    }

    $closeComponentWaitUrl = route('services.show', $modalBaseParams);
    $isComponentWaitError = $errors->status->any() && old('_status_modal') === 'component_wait';
    $componentWaitError = $isComponentWaitError ? $errors->status->first() : '';

    $initialWaitNote = $isComponentWaitError ? (string) old('note', '') : '';
    $initialWaitDuration = $isComponentWaitError ? (string) old('duration_amount', '') : '';
    $initialWaitUnit = $isComponentWaitError ? (string) old('duration_unit', 'DAY') : 'DAY';
    if (! in_array($initialWaitUnit, ['MINUTE', 'HOUR', 'DAY'], true)) {
        $initialWaitUnit = 'DAY';
    }
@endphp

<x-modal
    id="component-wait-modal"
    name="component-wait-modal"
    title="Menunggu Komponen"
    :eyebrow="ActorLabel::roleLabel($currentUser->role)"
    size="activity-modal"
    :open="$openComponentWaitModal"
    :close-href="$closeComponentWaitUrl"
>
    <form
        class="form-grid compact-form activity-upload-form"
        method="POST"
        action="{{ route('services.status.update', $service) }}"
        x-data="componentWaitForm({
            note: @js($initialWaitNote),
            durationAmount: @js($initialWaitDuration),
            durationUnit: @js($initialWaitUnit),
            initialError: @js($componentWaitError),
        })"
        @submit="handleSubmit($event)"
    >
        @csrf
        @if ($backUrl !== BackUrl::DEFAULT_SERVICES_PATH)
            <input type="hidden" name="back" value="{{ $backUrl }}">
        @endif
        <input type="hidden" name="status" value="{{ ServiceStatus::MENUNGGU_SPAREPART->value }}">
        <input type="hidden" name="_status_modal" value="component_wait">

        <p class="muted">Catat komponen yang ditunggu dan perkiraan waktu tunggunya untuk pelanggan.</p>

        <label>Komponen / Alasan Menunggu *
            <textarea
                data-autofocus
                name="note"
                required
                minlength="3"
                placeholder="Contoh: Menunggu SSD SATA 512 GB dari pemasok"
                x-model="note"
                @input="clearError()"
            >{{ $initialWaitNote }}</textarea>
        </label>

        <div class="activity-duration-row">
            <label>Durasi Menunggu *
                <input
                    inputmode="numeric"
                    min="1"
                    max="10000"
                    required
                    type="number"
                    name="duration_amount"
                    placeholder="Contoh: 2"
                    value="{{ $initialWaitDuration }}"
                    x-model="durationAmount"
                    @input="clearError()"
                >
            </label>

            <label>Satuan *
                <select
                    aria-label="Satuan durasi menunggu"
                    name="duration_unit"
                    x-model="durationUnit"
                    @change="clearError()"
                >
                    <option value="MINUTE" @selected($initialWaitUnit === 'MINUTE')>Menit</option>
                    <option value="HOUR" @selected($initialWaitUnit === 'HOUR')>Jam</option>
                    <option value="DAY" @selected($initialWaitUnit === 'DAY')>Hari</option>
                </select>
            </label>
        </div>

        <p
            class="error-text"
            role="alert"
            @if ($componentWaitError === '') x-cloak @endif
            x-show="errorText !== ''"
            x-text="errorText"
        >{{ $componentWaitError }}</p>

        <div class="search-inline form-actions">
            <a
                class="secondary-button"
                href="{{ $closeComponentWaitUrl }}"
                @click.prevent="$dispatch('close-modal', 'component-wait-modal')"
            >Batal</a>
            <button class="primary-button" type="submit">Simpan Status</button>
        </div>
    </form>
</x-modal>
