@php
    use App\Enums\DiagnosisSubmission;
    use App\Support\BackUrl;

    $baseRouteParams = ['service' => $service];
    if ($backUrl !== BackUrl::DEFAULT_SERVICES_PATH) {
        $baseRouteParams['back'] = $backUrl;
    }

    $addDiagnosisUrl = route('services.show', array_merge($baseRouteParams, ['add_diagnosis' => 1])).'#panel-diagnosis';
    $cancelDiagnosisUrl = route('services.show', $baseRouteParams).'#panel-diagnosis';

    $hasDiagnosisFormOld = in_array(old('_diagnosis_form'), ['create', 'edit'], true);
    $initialEditingId = $editingDiagnosis?->id;
    $initialFormAction = $editingDiagnosis !== null
        ? route('diagnoses.update', $editingDiagnosis)
        : route('services.diagnoses.store', $service);

    $initialDiagnosis = $hasDiagnosisFormOld
        ? (string) old('diagnosis', '')
        : (string) ($editingDiagnosis?->diagnosis ?? '');
    $initialDamageFound = $hasDiagnosisFormOld
        ? (string) old('damage_found', '')
        : (string) ($editingDiagnosis?->damage_found ?? '');
    $initialRecommendedAction = $hasDiagnosisFormOld
        ? (string) old('recommended_action', '')
        : (string) ($editingDiagnosis?->recommended_action ?? '');
    $initialTechnicianNote = $hasDiagnosisFormOld
        ? (string) old('technician_note', '')
        : (string) ($editingDiagnosis?->technician_note ?? '');

    $editableDiagnoses = [];
    if ($canTechnicianAddDiagnosis) {
        foreach ($diagnoses as $row) {
            if ($row->technician_id === $currentUser->id && $row->submission_status === DiagnosisSubmission::DRAFT) {
                $editableDiagnoses[$row->id] = [
                    'id' => $row->id,
                    'updateUrl' => route('diagnoses.update', $row),
                    'diagnosis' => $row->diagnosis,
                    'damage_found' => (string) ($row->damage_found ?? ''),
                    'recommended_action' => (string) ($row->recommended_action ?? ''),
                    'technician_note' => (string) ($row->technician_note ?? ''),
                ];
            }
        }
    }
@endphp

<x-collapsible-section
    id="panel-diagnosis"
    title="Diagnosis"
    :meta="$diagnoses->count() . ' data'"
    :open="true"
>
    <div
        x-data="diagnosisPanel({
            showForm: @js($openDiagnosisForm),
            editingId: @js($initialEditingId),
            createUrl: @js(route('services.diagnoses.store', $service)),
            editableMap: @js($editableDiagnoses),
            diagnosis: @js($initialDiagnosis),
            damageFound: @js($initialDamageFound),
            recommendedAction: @js($initialRecommendedAction),
            technicianNote: @js($initialTechnicianNote),
        })"
    >
        <div class="section-title">
            <div>
                <h3>Diagnosis</h3>
                <p class="muted">Catat hasil pemeriksaan lalu ajukan kepada Admin Service.</p>
            </div>
            @if ($canTechnicianAddDiagnosis)
                <a
                    class="secondary-button"
                    href="{{ $addDiagnosisUrl }}"
                    @if ($openDiagnosisForm) x-cloak @endif
                    x-show="!showForm"
                    @click.prevent="openCreate()"
                >
                    <x-icon name="Plus" :size="15" />
                    {{ $hasReviewedDiagnosis ? 'Diagnosis Tambahan' : 'Tambah Diagnosis' }}
                </a>
            @endif
        </div>

        @if (! $isAssignedTechnician)
            <p class="field-hint">Diagnosis dapat dilihat, tetapi hanya teknisi yang ditugaskan yang dapat menambah atau mengubahnya.</p>
        @endif

        @if ($canTechnicianAddDiagnosis)
            <form
                class="form-grid compact-form"
                method="POST"
                action="{{ $initialFormAction }}"
                :action="formAction"
                @if (! $openDiagnosisForm) x-cloak @endif
                x-show="showForm"
            >
                @csrf
                <input
                    type="hidden"
                    name="_method"
                    value="PUT"
                    @disabled($initialEditingId === null)
                    :disabled="editingId === null"
                >
                <input
                    type="hidden"
                    name="_diagnosis_form"
                    value="{{ $initialEditingId !== null ? 'edit' : 'create' }}"
                    :value="editingId !== null ? 'edit' : 'create'"
                >
                <input
                    type="hidden"
                    name="_diagnosis_id"
                    value="{{ $initialEditingId ?? '' }}"
                    :value="editingId ?? ''"
                >
                @if ($backUrl !== BackUrl::DEFAULT_SERVICES_PATH)
                    <input type="hidden" name="back" value="{{ $backUrl }}">
                @endif

                @if ($errors->diagnosis->any() && $hasDiagnosisFormOld)
                    <p class="error-text" role="alert">{{ $errors->diagnosis->first() }}</p>
                @endif

                <textarea
                    name="diagnosis"
                    placeholder="Hasil diagnosis"
                    x-ref="diagnosisInput"
                    x-model="diagnosis"
                >{{ $initialDiagnosis }}</textarea>
                <input
                    type="text"
                    name="damage_found"
                    placeholder="Kerusakan ditemukan optional"
                    value="{{ $initialDamageFound }}"
                    x-model="damageFound"
                >
                <input
                    type="text"
                    name="recommended_action"
                    placeholder="Rekomendasi tindakan optional"
                    value="{{ $initialRecommendedAction }}"
                    x-model="recommendedAction"
                >
                <input
                    type="text"
                    name="technician_note"
                    placeholder="Catatan teknisi optional"
                    value="{{ $initialTechnicianNote }}"
                    x-model="technicianNote"
                >

                <div class="search-inline">
                    <button
                        class="primary-button"
                        type="submit"
                        x-text="editingId !== null ? 'Update Draft Diagnosis' : 'Simpan Diagnosis'"
                    >{{ $initialEditingId !== null ? 'Update Draft Diagnosis' : 'Simpan Diagnosis' }}</button>
                    <a
                        class="secondary-button"
                        href="{{ $cancelDiagnosisUrl }}"
                        @click.prevent="cancel()"
                    >Batal</a>
                </div>
            </form>
        @endif

        <x-data-table
            :columns="['Diagnosis', 'Rekomendasi', 'Status', 'Aksi']"
            :empty="$diagnoses->isEmpty()"
        >
            @foreach ($diagnoses as $row)
                @php
                    $canEditOrSubmit = $canTechnicianAddDiagnosis
                        && $row->technician_id === $currentUser->id
                        && $row->submission_status === DiagnosisSubmission::DRAFT;
                    $editUrlForRow = route('services.show', array_merge($baseRouteParams, ['edit_diagnosis' => $row->id])).'#panel-diagnosis';
                @endphp
                <tr>
                    <td>{{ $row->diagnosis }}</td>
                    <td>{{ $row->recommended_action ?: ($row->damage_found ?: ($row->technician_note ?: '-')) }}</td>
                    <td><x-status-badge :status="$row->submission_status" /></td>
                    <td>
                        @if ($canEditOrSubmit)
                            <div class="search-inline">
                                <a
                                    class="secondary-button"
                                    href="{{ $editUrlForRow }}"
                                    @click.prevent="openEdit({{ $row->id }})"
                                >Edit</a>
                                <form
                                    class="inline-form"
                                    method="POST"
                                    action="{{ route('diagnoses.submit', $row) }}"
                                    x-data="confirmSubmit({
                                        eyebrow: @js($service->service_code),
                                        title: 'Ajukan diagnosis ke Admin?',
                                        message: 'Diagnosis dikirim ke Admin Service untuk ditinjau dan disiapkan estimasinya.',
                                        confirmLabel: 'Ya, Ajukan',
                                    })"
                                    @submit="handleSubmit($event)"
                                >
                                    @csrf
                                    @if ($backUrl !== BackUrl::DEFAULT_SERVICES_PATH)
                                        <input type="hidden" name="back" value="{{ $backUrl }}">
                                    @endif
                                    <button class="secondary-button" type="submit">Ajukan ke Admin</button>
                                </form>
                            </div>
                        @else
                            -
                        @endif
                    </td>
                </tr>
            @endforeach
        </x-data-table>
    </div>
</x-collapsible-section>
