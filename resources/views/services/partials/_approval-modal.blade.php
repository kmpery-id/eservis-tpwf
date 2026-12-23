@php
    use App\Enums\ApprovalSource;
    use App\Enums\ApprovalStatus;
    use App\Enums\ItemType;
    use App\Enums\ServiceStatus;
    use App\Support\ActorLabel;
    use App\Support\BackUrl;
    use App\Support\Format;

    $initialDecision = old('status', ApprovalStatus::APPROVED->value);
    if (! in_array($initialDecision, [
        ApprovalStatus::APPROVED->value,
        ApprovalStatus::REJECTED->value,
        ApprovalStatus::REVISION_REQUESTED->value,
    ], true)) {
        $initialDecision = ApprovalStatus::APPROVED->value;
    }

    $initialApprovalNote = (string) old('note', '');
    $canSubmitApproval = $pendingItems->isNotEmpty() || $service->status === ServiceStatus::MENUNGGU_PERSETUJUAN;
    $pendingTotalFormatted = Format::rupiah($pendingServiceFeeTotal);
    $decisionOptions = [
        ApprovalStatus::APPROVED->value => 'Disetujui',
        ApprovalStatus::REJECTED->value => 'Ditolak',
        ApprovalStatus::REVISION_REQUESTED->value => 'Minta Revisi',
    ];
@endphp

<x-anchor-bubble
    id="approval-modal"
    name="approval-modal"
    title="Approval Pelanggan"
    :eyebrow="$service->service_code"
    tone="brand"
    :brand-head="true"
    :max-width="1000"
    panel-class="approval-bubble"
    modal-size="approval-modal"
    pill-icon="ClipboardCheck"
    pill-label="Approval"
    pill-class="primary-button icon-button"
    close-label="Tutup approval pelanggan"
    :open="$openApprovalModal"
>
    <div class="approval-modal-content">
        <div class="approval-proposal-summary">
            @if ($service->estimated_cost > 0)
                <div>
                    <span>Estimasi awal</span>
                    <strong>{{ Format::rupiah($service->estimated_cost) }}</strong>
                </div>
            @endif
            <div>
                <span>Estimasi selesai</span>
                <strong>{{ Format::dateText($service->estimated_completion) }}</strong>
            </div>
            <div>
                <span>Total pengajuan jasa</span>
                <strong>{{ $pendingTotalFormatted }}</strong>
            </div>
        </div>

        <div class="approval-proposal-detail">
            <section>
                <h3>Ringkasan Diagnosis</h3>
                @forelse ($diagnoses as $diagnosis)
                    <div class="approval-detail-item">
                        <strong>{{ $diagnosis->diagnosis }}</strong>
                        <p>{{ $diagnosis->damage_found ?: 'Kerusakan tidak dirinci.' }}</p>
                        <small>
                            Rekomendasi: {{ $diagnosis->recommended_action ?: '-' }}{{ $diagnosis->technician_note ? ' · Catatan: ' . $diagnosis->technician_note : '' }}
                        </small>
                    </div>
                @empty
                    <p class="muted">Belum ada diagnosis.</p>
                @endforelse
            </section>

            <section>
                <h3>Kebutuhan Komponen</h3>
                @forelse ($pendingComponents as $component)
                    <p>{{ $component->item_name }} × {{ $component->qty }}{{ $component->description ? ' (' . $component->description . ')' : '' }}</p>
                @empty
                    <p class="muted">Tidak ada komponen pada pengajuan ini.</p>
                @endforelse
                <small class="muted">Komponen dicatat sebagai kebutuhan tanpa harga; transaksi komponen terpisah di kasir.</small>
            </section>

            <section>
                <h3>Biaya Jasa</h3>
                @forelse ($pendingServiceFees as $fee)
                    <p>{{ $fee->item_name }} × {{ $fee->qty }}: <strong>{{ Format::rupiah((int) ($fee->subtotal ?? 0)) }}</strong>{{ $fee->description ? ' · ' . $fee->description : '' }}</p>
                @empty
                    <p class="muted">Belum ada biaya jasa pending.</p>
                @endforelse
            </section>
        </div>

        @if ($errors->approval->any())
            <p class="error-text" role="alert">{{ $errors->approval->first() }}</p>
        @endif

        <form
            class="form-grid compact-form approval-form"
            method="POST"
            action="{{ route('services.approvals.store', $service) }}"
            x-data="approvalForm({
                serviceCode: @js($service->service_code),
                decision: @js($initialDecision),
                totalFormatted: @js($pendingTotalFormatted),
            })"
            @submit="handleSubmit($event)"
        >
            @csrf
            @if ($backUrl !== BackUrl::DEFAULT_SERVICES_PATH)
                <input type="hidden" name="back" value="{{ $backUrl }}">
            @endif

            <label>Keputusan
                <x-select
                    aria-label="Keputusan pelanggan"
                    name="status"
                    :options="$decisionOptions"
                    :value="$initialDecision"
                    :autofocus="true"
                    x-model="decision"
                />
            </label>

            <label>Catatan Komunikasi
                <textarea
                    name="note"
                    placeholder="Catatan komunikasi pelanggan"
                >{{ $initialApprovalNote }}</textarea>
            </label>

            <button
                class="primary-button"
                type="submit"
                @disabled(! $canSubmitApproval)
            >Catat Approval</button>
        </form>

        <div class="approval-history">
            <h3>Riwayat Approval</h3>
            <x-data-table
                :columns="['Kode', 'Keputusan', 'Total Jasa', 'Ringkasan Pengajuan', 'Catatan', 'Dicatat Oleh', 'Waktu']"
                :empty="$approvals->isEmpty()"
            >
                @foreach ($approvals as $approval)
                    @php
                        $snapshot = is_array($approval->proposal_snapshot_json)
                            ? $approval->proposal_snapshot_json
                            : [];
                        $diagCount = is_array($snapshot['diagnoses'] ?? null)
                            ? count($snapshot['diagnoses'])
                            : 0;
                        $compCount = is_array($snapshot['components'] ?? null)
                            ? count($snapshot['components'])
                            : 0;
                        $feeCount = is_array($snapshot['serviceFees'] ?? null)
                            ? count($snapshot['serviceFees'])
                            : $approval->items->where('item_type_snapshot', ItemType::SERVICE)->count();
                        $recordedBy = $approval->confirmation_source === ApprovalSource::CUSTOMER_TRACKING
                            ? 'Pelanggan (Tracking)'
                            : ActorLabel::name($approval->confirmer, $service->creator);
                    @endphp
                    <tr>
                        <td>{{ $approval->approval_code }}</td>
                        <td><x-status-badge :status="$approval->status" /></td>
                        <td>{{ Format::rupiah((int) $approval->total_service_cost_snapshot) }}</td>
                        <td>
                            <span class="approval-history-summary">{{ $diagCount }} diagnosis · {{ $compCount }} komponen · {{ $feeCount }} biaya jasa</span>
                        </td>
                        <td>
                            <span
                                class="{{ $approval->note ? 'approval-history-note' : 'approval-history-note is-empty' }}"
                                title="{{ $approval->note ?: 'Tidak ada catatan' }}"
                            >{{ $approval->note ?: '-' }}</span>
                        </td>
                        <td>{{ $recordedBy }}</td>
                        <td>{{ Format::dateText($approval->confirmed_at) }}</td>
                    </tr>
                @endforeach
            </x-data-table>
        </div>
    </div>
</x-anchor-bubble>
