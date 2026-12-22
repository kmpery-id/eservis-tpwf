@php
    use App\Models\Service;
    use App\Services\FinancialSummary;
    use App\Services\TicketAssignmentService;
    use App\Support\Format;
    use App\Support\StatusLabel;

    $latestTimestamp = $timeline->last()?->created_at ?? $service->received_at;

    $initialTransferType = old('transfer_type', TicketAssignmentService::TRANSFER_TECHNICIAN);
    if (! in_array($initialTransferType, [TicketAssignmentService::TRANSFER_TECHNICIAN, TicketAssignmentService::TRANSFER_WARRANTY_CLAIM], true)) {
        $initialTransferType = TicketAssignmentService::TRANSFER_TECHNICIAN;
    }

    $initialTechnicianId = $initialTransferType === TicketAssignmentService::TRANSFER_WARRANTY_CLAIM
        ? ''
        : (string) old('technician_id', '');
    $initialReason = (string) old('reason', '');
@endphp

<aside class="panel ticket-action-panel">
    {{-- Slot blok Perbarui Status & Tindak Lanjut ditambahkan di T11. --}}

    <div class="side-block">
        <h3>Detail</h3>
        <dl class="side-detail-list">
            <dt>Admin Penerima</dt>
            <dd>{{ $service->creator?->name ?? '-' }}</dd>

            <dt>Teknisi Ditugaskan</dt>
            <dd>{{ $isClaimTicket ? 'Claim Garansi' : ($service->technician?->name ?? 'Belum ditentukan') }}</dd>

            <dt>Jenis Servis</dt>
            <dd>{{ $service->service_type ?: Service::TYPE_GENERAL }}</dd>

            @if ($isOffice)
                @if ($financialSummary->costSource === FinancialSummary::COST_SOURCE_APPROVED || $financialSummary->estimatedCost > 0)
                    <dt>{{ $financialSummary->costSource === FinancialSummary::COST_SOURCE_APPROVED ? 'Total Jasa' : 'Estimasi Biaya' }}</dt>
                    <dd>{{ Format::rupiah($financialSummary->serviceCost) }}</dd>
                @else
                    <dt>Total Jasa</dt>
                    <dd>{{ $isClaimTicket ? 'Tanpa biaya' : 'Menunggu persetujuan' }}</dd>
                @endif

                <dt>Total Dibayar</dt>
                <dd>{{ Format::rupiah($financialSummary->paid) }}</dd>

                <dt>Status Pembayaran</dt>
                <dd>{{ StatusLabel::text($financialSummary->paymentStatus) }}</dd>
            @endif

            <dt>Estimasi Selesai</dt>
            <dd>{{ Format::dateText($service->estimated_completion) }}</dd>

            <dt>Terakhir Diperbarui</dt>
            <dd>{{ Format::dateText($latestTimestamp) }}</dd>
        </dl>
    </div>

    {{-- Slot blok Ulasan Pelanggan ditambahkan di T12. --}}

    @if ($canTransfer)
        <div class="side-block">
            <h3>Alihkan Tiket</h3>
            <p class="muted">Alihkan pengerjaan tiket ini ke teknisi lain atau ke claim garansi produk jika masih bergaransi.</p>

            @if ($errors->transfer->any())
                <p class="error-text" role="alert">{{ $errors->transfer->first() }}</p>
            @endif

            <form
                class="form-grid compact-form transfer-form"
                method="POST"
                action="{{ route('services.assign-technician', $service) }}"
                x-data="transferTicketForm({
                    transferType: @js($initialTransferType),
                    technicianId: @js($initialTechnicianId),
                })"
            >
                @csrf
                @if ($backUrl !== \App\Support\BackUrl::DEFAULT_SERVICES_PATH)
                    <input type="hidden" name="back" value="{{ $backUrl }}">
                @endif

                <label class="radio-row">
                    <input
                        type="radio"
                        name="transfer_type"
                        value="{{ TicketAssignmentService::TRANSFER_TECHNICIAN }}"
                        @checked($initialTransferType === TicketAssignmentService::TRANSFER_TECHNICIAN)
                        x-model="transferType"
                    >
                    Teknisi lain
                </label>

                <label class="radio-row">
                    <input
                        type="radio"
                        name="transfer_type"
                        value="{{ TicketAssignmentService::TRANSFER_WARRANTY_CLAIM }}"
                        @checked($initialTransferType === TicketAssignmentService::TRANSFER_WARRANTY_CLAIM)
                        x-model="transferType"
                        @change="onSelectWarranty()"
                    >
                    Claim garansi produk
                </label>

                <label x-show="transferType === 'TECHNICIAN'" @if ($initialTransferType === TicketAssignmentService::TRANSFER_WARRANTY_CLAIM) x-cloak @endif>
                    Teknisi
                    <select
                        aria-label="Teknisi tujuan"
                        name="technician_id"
                        x-model="technicianId"
                        :disabled="transferType !== 'TECHNICIAN'"
                    >
                        <option value="">-- Pilih Teknisi --</option>
                        @foreach ($technicians as $technician)
                            <option
                                value="{{ $technician->id }}"
                                @selected($initialTechnicianId === (string) $technician->id)
                            >{{ $technician->name }}</option>
                        @endforeach
                    </select>
                </label>

                <label>
                    Alasan
                    <textarea
                        name="reason"
                        placeholder="Jelaskan alasan pengalihan tiket ini"
                        required
                    >{{ $initialReason }}</textarea>
                </label>

                <button
                    class="danger-button"
                    type="submit"
                    :disabled="transferType === 'TECHNICIAN' && !technicianId"
                >
                    Alihkan
                </button>
            </form>
        </div>
    @endif

    @if ($isTechnician)
        <div class="side-block">
            <h3>Progress Pengerjaan</h3>
            <dl class="side-detail-list">
                <dt>Status Pengerjaan</dt>
                <dd>{{ StatusLabel::text($service->status) }}</dd>

                <dt>Status Diagnosis</dt>
                <dd>{{ $latestDiagnosis ? StatusLabel::text($latestDiagnosis->submission_status) : 'Belum ada diagnosis' }}</dd>
            </dl>

            @if (! $isAssignedTechnician)
                <p class="field-hint">Mode lihat saja. Aksi hanya tersedia untuk teknisi yang ditugaskan.</p>
            @endif

            @if ($isAssignedTechnician && $service->status === \App\Enums\ServiceStatus::MASUK)
                <form
                    class="side-actions"
                    method="POST"
                    action="{{ route('services.start-check', $service) }}"
                >
                    @csrf
                    @if ($backUrl !== \App\Support\BackUrl::DEFAULT_SERVICES_PATH)
                        <input type="hidden" name="back" value="{{ $backUrl }}">
                    @endif
                    <button class="primary-button full-button" type="submit">Mulai Pemeriksaan</button>
                </form>
            @endif
            {{-- Slot tombol progres lanjutan (Lanjutkan Pengerjaan/Menunggu Komponen/Tandai Selesai) ditambahkan di T11. --}}
        </div>
    @endif
</aside>
