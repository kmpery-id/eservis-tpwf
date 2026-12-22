@php
    use App\Enums\ApprovalStatus;
    use App\Enums\DiagnosisSubmission;
    use App\Support\BackUrl;
    use App\Support\Format;

    $baseRouteParams = ['service' => $service];
    if ($backUrl !== BackUrl::DEFAULT_SERVICES_PATH) {
        $baseRouteParams['back'] = $backUrl;
    }

    $addComponentUrl = route('services.show', array_merge($baseRouteParams, ['add_component' => 1])).'#panel-estimate';
    $cancelEstimateUrl = route('services.show', $baseRouteParams).'#panel-estimate';

    $oldEstimateForm = (string) old('_estimate_form', '');
    $hasComponentOld = $oldEstimateForm === 'component';
    $hasFeeOld = in_array($oldEstimateForm, ['service_fee_create', 'service_fee_edit'], true);

    $initialComponentName = $hasComponentOld ? (string) old('item_name', '') : '';
    $initialComponentQty = $hasComponentOld ? (string) old('qty', '1') : '1';
    $initialComponentDesc = $hasComponentOld ? (string) old('description', '') : '';

    $initialEditingItemId = $editingServiceFee?->id;
    $initialFeeAction = $editingServiceFee !== null
        ? route('service-items.update', $editingServiceFee)
        : route('services.items.store', $service);

    $initialFeeName = $hasFeeOld
        ? (string) old('item_name', '')
        : (string) ($editingServiceFee?->item_name ?? '');
    $initialFeeQty = $hasFeeOld
        ? (string) old('qty', '1')
        : (string) ($editingServiceFee?->qty ?? '1');
    $rawInitialPrice = $hasFeeOld
        ? old('unit_price', '')
        : ($editingServiceFee?->unit_price ?? null);
    $initialFeeUnitPriceInt = is_numeric($rawInitialPrice)
        ? max(0, (int) $rawInitialPrice)
        : (is_scalar($rawInitialPrice) && preg_replace('/\D/', '', (string) $rawInitialPrice) !== ''
            ? (int) preg_replace('/\D/', '', (string) $rawInitialPrice)
            : 0);
    $initialFeePriceDisplay = $initialFeeUnitPriceInt > 0
        ? number_format($initialFeeUnitPriceInt, 0, ',', '.')
        : '';
    $initialFeeDesc = $hasFeeOld
        ? (string) old('description', '')
        : (string) ($editingServiceFee?->description ?? '');

    $editableServiceFees = [];
    if ($canOperate && $serviceFeeMutable) {
        foreach ($serviceFees as $fee) {
            if (in_array($fee->approval_status, [ApprovalStatus::PENDING, ApprovalStatus::REVISION_REQUESTED], true)) {
                $editableServiceFees[$fee->id] = [
                    'id' => $fee->id,
                    'updateUrl' => route('service-items.update', $fee),
                    'item_name' => $fee->item_name,
                    'qty' => $fee->qty,
                    'unit_price' => (int) ($fee->unit_price ?? 0),
                    'description' => (string) ($fee->description ?? ''),
                ];
            }
        }
    }
@endphp

<section
    id="panel-estimate"
    class="panel estimate-panel"
    x-data="estimatePanel({
        showComponentForm: @js($openComponentForm),
        editingItemId: @js($initialEditingItemId),
        createItemUrl: @js(route('services.items.store', $service)),
        editableFees: @js($editableServiceFees),
        feeName: @js($initialFeeName),
        feeQty: @js($initialFeeQty),
        feeUnitPrice: @js($initialFeeUnitPriceInt),
        feeDescription: @js($initialFeeDesc),
    })"
>
    <div class="section-title compact-section-title">
        <div>
            <h3>Estimasi &amp; Biaya Servis</h3>
            <p class="muted">Komponen dan biaya jasa berdasarkan hasil diagnosis teknisi.</p>
        </div>
        @if ($latestDiagnosis)
            <x-status-badge :status="$latestDiagnosis->submission_status" />
        @else
            <span class="muted">Menunggu diagnosis</span>
        @endif
    </div>

    @if ($errors->estimate->any())
        <p class="error-text" role="alert">{{ $errors->estimate->first() }}</p>
    @endif

    @if ($latestDiagnosis)
        <div class="diagnosis-action-strip">
            <div>
                <span>Hasil diagnosis teknisi</span>
                <strong>{{ $latestDiagnosis->diagnosis }}</strong>
                <small>{{ $latestDiagnosis->recommended_action ?: ($latestDiagnosis->damage_found ?: 'Tidak ada rekomendasi tambahan') }}</small>
            </div>
            <x-status-badge :status="$latestDiagnosis->submission_status" />
        </div>
    @else
        <p class="muted">Belum ada diagnosis yang diajukan teknisi. Estimasi dapat dibuat setelah diagnosis tersedia.</p>
    @endif

    <div class="estimate-section">
        <div class="section-title compact-section-title">
            <div>
                <h3>1. Kebutuhan Komponen</h3>
                <p class="muted">Opsional, tanpa harga.</p>
            </div>
            @if ($canAdminAddComponent)
                <a
                    class="secondary-button"
                    href="{{ $addComponentUrl }}"
                    @if ($openComponentForm) x-cloak @endif
                    x-show="!showComponentForm"
                    @click.prevent="openComponentForm()"
                >
                    <x-icon name="Plus" :size="15" />
                    Tambah
                </a>
            @endif
        </div>

        @if ($canAdminAddComponent)
            <form
                class="form-grid compact-form estimate-inline-form"
                method="POST"
                action="{{ route('services.items.store', $service) }}"
                @if (! $openComponentForm) x-cloak @endif
                x-show="showComponentForm"
            >
                @csrf
                <input type="hidden" name="item_type" value="COMPONENT">
                <input type="hidden" name="diagnosis_id" value="{{ $latestDiagnosis->id }}">
                <input type="hidden" name="_estimate_form" value="component">
                @if ($backUrl !== BackUrl::DEFAULT_SERVICES_PATH)
                    <input type="hidden" name="back" value="{{ $backUrl }}">
                @endif

                <label>Komponen
                    <input
                        type="text"
                        name="item_name"
                        required
                        placeholder="Contoh: SSD SATA 512 GB"
                        value="{{ $initialComponentName }}"
                        x-ref="componentNameInput"
                    >
                </label>

                <label>Jumlah
                    <input
                        type="number"
                        name="qty"
                        min="1"
                        required
                        value="{{ $initialComponentQty }}"
                    >
                </label>

                <label>Catatan
                    <input
                        type="text"
                        name="description"
                        placeholder="Keterangan optional"
                        value="{{ $initialComponentDesc }}"
                    >
                </label>

                <div class="search-inline">
                    <button class="primary-button" type="submit">Simpan</button>
                    <a
                        class="secondary-button"
                        href="{{ $cancelEstimateUrl }}"
                        @click.prevent="closeComponentForm()"
                    >Batal</a>
                </div>
            </form>
        @endif

        @if ($components->isNotEmpty())
            <x-data-table :columns="['Komponen', 'Jumlah', 'Catatan', 'Status', 'Aksi']">
                @foreach ($components as $item)
                    @php
                        $canDeleteComponent = $canAdminAddComponent
                            && $item->approval_status === ApprovalStatus::PENDING
                            && ! $item->is_locked
                            && ! (bool) $item->has_approval_history;
                    @endphp
                    <tr>
                        <td>{{ $item->item_name }}</td>
                        <td>{{ $item->qty }}</td>
                        <td>{{ $item->description ?: '-' }}</td>
                        <td><x-status-badge :status="$item->approval_status" /></td>
                        <td>
                            @if ($canDeleteComponent)
                                <form
                                    class="inline-form"
                                    method="POST"
                                    action="{{ route('service-items.destroy', $item) }}"
                                    x-data="confirmSubmit({
                                        title: 'Hapus komponen?',
                                        message: @js($item->item_name . ' akan dihapus dari rincian tiket ini.'),
                                        confirmLabel: 'Hapus',
                                        tone: 'danger',
                                    })"
                                    @submit="handleSubmit($event)"
                                >
                                    @csrf
                                    @method('DELETE')
                                    @if ($backUrl !== BackUrl::DEFAULT_SERVICES_PATH)
                                        <input type="hidden" name="back" value="{{ $backUrl }}">
                                    @endif
                                    <button class="table-link danger-link" type="submit">Hapus</button>
                                </form>
                            @else
                                -
                            @endif
                        </td>
                    </tr>
                @endforeach
            </x-data-table>
        @else
            <p class="empty-inline">Belum ada kebutuhan komponen.</p>
        @endif
    </div>

    <div class="estimate-section">
        <div class="section-title compact-section-title">
            <div>
                <h3>2. Biaya Jasa</h3>
                <p class="muted">Masukkan jasa dan harga yang akan diajukan ke pelanggan.</p>
            </div>
        </div>

        @if ($latestDiagnosis && $serviceFeeMutable && $canOperate)
            <form
                class="form-grid compact-form estimate-fee-form"
                method="POST"
                action="{{ $initialFeeAction }}"
                :action="feeFormAction"
            >
                @csrf
                <input
                    type="hidden"
                    name="_method"
                    value="PUT"
                    @disabled($initialEditingItemId === null)
                    :disabled="editingItemId === null"
                >
                <input type="hidden" name="item_type" value="SERVICE">
                <input
                    type="hidden"
                    name="_estimate_form"
                    value="{{ $initialEditingItemId !== null ? 'service_fee_edit' : 'service_fee_create' }}"
                    :value="editingItemId !== null ? 'service_fee_edit' : 'service_fee_create'"
                >
                <input
                    type="hidden"
                    name="_edit_item_id"
                    value="{{ $initialEditingItemId ?? '' }}"
                    :value="editingItemId ?? ''"
                >
                @if ($backUrl !== BackUrl::DEFAULT_SERVICES_PATH)
                    <input type="hidden" name="back" value="{{ $backUrl }}">
                @endif

                <label>Nama Jasa
                    <input
                        type="text"
                        name="item_name"
                        required
                        placeholder="Contoh: Install OS"
                        value="{{ $initialFeeName }}"
                        x-ref="feeNameInput"
                        x-model="feeName"
                    >
                </label>

                <label>Qty
                    <input
                        type="number"
                        name="qty"
                        min="1"
                        required
                        value="{{ $initialFeeQty }}"
                        x-model="feeQty"
                    >
                </label>

                <label>Harga
                    <div class="money-input">
                        <span>Rp</span>
                        <input
                            aria-label="Harga jasa"
                            inputmode="numeric"
                            placeholder="0"
                            type="text"
                            name="unit_price"
                            :name="null"
                            value="{{ $initialFeePriceDisplay }}"
                            x-model="feePriceDisplay"
                            @focus="$event.currentTarget.select()"
                            @input="onPriceInput($event)"
                        >
                        <input
                            type="hidden"
                            name="unit_price"
                            disabled
                            :disabled="false"
                            :value="feeUnitPrice"
                        >
                    </div>
                </label>

                <label>Keterangan
                    <input
                        type="text"
                        name="description"
                        placeholder="Optional"
                        value="{{ $initialFeeDesc }}"
                        x-model="feeDescription"
                    >
                </label>

                <div class="search-inline">
                    <button
                        class="primary-button"
                        type="submit"
                        x-text="editingItemId !== null ? 'Update Biaya' : 'Simpan Biaya'"
                    >{{ $initialEditingItemId !== null ? 'Update Biaya' : 'Simpan Biaya' }}</button>
                    <a
                        class="secondary-button"
                        href="{{ $cancelEstimateUrl }}"
                        @if ($initialEditingItemId === null) x-cloak @endif
                        x-show="editingItemId !== null"
                        @click.prevent="cancelEditFee()"
                    >Batal</a>
                </div>
            </form>
        @endif

        @if ($serviceFees->isNotEmpty())
            <x-data-table :columns="['Jasa', 'Qty', 'Harga', 'Subtotal', 'Status', 'Aksi']">
                @foreach ($serviceFees as $item)
                    @php
                        $canEditFee = $canOperate
                            && $serviceFeeMutable
                            && in_array($item->approval_status, [ApprovalStatus::REVISION_REQUESTED, ApprovalStatus::PENDING], true);
                        $canDeleteFee = $canEditFee
                            && $item->approval_status === ApprovalStatus::PENDING
                            && ! $item->is_locked
                            && ! (bool) $item->has_approval_history;
                        $editFeeUrl = route('services.show', array_merge($baseRouteParams, ['edit_item' => $item->id])).'#panel-estimate';
                    @endphp
                    <tr>
                        <td>{{ $item->item_name }}</td>
                        <td>{{ $item->qty }}</td>
                        <td>{{ Format::rupiah((int) ($item->unit_price ?? 0)) }}</td>
                        <td>{{ Format::rupiah((int) ($item->subtotal ?? 0)) }}</td>
                        <td><x-status-badge :status="$item->approval_status" /></td>
                        <td>
                            @if ($canEditFee)
                                <div class="search-inline">
                                    <a
                                        class="secondary-button"
                                        href="{{ $editFeeUrl }}"
                                        @click.prevent="startEditFee({{ $item->id }})"
                                    >Edit</a>
                                    @if ($canDeleteFee)
                                        <form
                                            class="inline-form"
                                            method="POST"
                                            action="{{ route('service-items.destroy', $item) }}"
                                            x-data="confirmSubmit({
                                                title: 'Hapus biaya jasa?',
                                                message: @js($item->item_name . ' akan dihapus dari rincian tiket ini.'),
                                                confirmLabel: 'Hapus',
                                                tone: 'danger',
                                            })"
                                            @submit="handleSubmit($event)"
                                        >
                                            @csrf
                                            @method('DELETE')
                                            @if ($backUrl !== BackUrl::DEFAULT_SERVICES_PATH)
                                                <input type="hidden" name="back" value="{{ $backUrl }}">
                                            @endif
                                            <button class="table-link danger-link" type="submit">Hapus</button>
                                        </form>
                                    @endif
                                </div>
                            @else
                                -
                            @endif
                        </td>
                    </tr>
                @endforeach
            </x-data-table>
        @else
            <p class="empty-inline">Belum ada biaya jasa.</p>
        @endif

        @if (! $serviceFeeMutable)
            <p class="field-hint">Biaya jasa dikunci karena transaksi sudah lunas atau tiket sudah selesai/ditutup.</p>
        @endif
    </div>

    <div class="estimate-submit-bar">
        <div>
            <span>Total estimasi jasa</span>
            <strong>{{ Format::rupiah($totalEstimateServiceFees) }}</strong>
            @if ($latestDiagnosis?->submission_status === DiagnosisSubmission::SUBMITTED && ! $hasPendingServiceFee)
                <small>Tambahkan minimal satu biaya jasa untuk melanjutkan.</small>
            @endif
        </div>

        @if ($latestDiagnosis?->submission_status === DiagnosisSubmission::SUBMITTED && $canOperate)
            <form
                class="inline-form"
                method="POST"
                action="{{ route('diagnoses.review', $latestDiagnosis) }}"
                x-data="confirmSubmit({
                    eyebrow: @js($service->service_code),
                    title: 'Siapkan approval pelanggan?',
                    message: 'Rincian biaya jasa saat ini diajukan ke pelanggan dan status tiket berubah menjadi Menunggu Persetujuan.',
                    confirmLabel: 'Ya, Ajukan',
                })"
                @submit="handleSubmit($event)"
            >
                @csrf
                @if ($backUrl !== BackUrl::DEFAULT_SERVICES_PATH)
                    <input type="hidden" name="back" value="{{ $backUrl }}">
                @endif
                <button
                    class="primary-button"
                    type="submit"
                    @disabled(! $hasPendingServiceFee)
                >Simpan &amp; Siapkan Approval</button>
            </form>
        @elseif ($latestDiagnosis?->submission_status === DiagnosisSubmission::REVIEWED && $estimateApprovalStatus !== null)
            <x-status-badge :status="$estimateApprovalStatus" />
        @endif
    </div>
</section>
