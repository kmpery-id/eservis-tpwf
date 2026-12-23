@php
    use App\Enums\ServiceStatus;
    use App\Models\Service;
    use App\Services\FinancialSummary;
    use App\Services\ProgressService;
    use App\Services\TicketAssignmentService;
    use App\Support\BackUrl;
    use App\Support\Format;
    use App\Support\ReviewMeta;
    use App\Support\StatusLabel;

    $latestTimestamp = $timeline->last()?->created_at ?? $service->received_at;

    $sidebarRouteParams = ['service' => $service];
    if ($backUrl !== BackUrl::DEFAULT_SERVICES_PATH) {
        $sidebarRouteParams['back'] = $backUrl;
    }

    $openComponentWaitUrl = route('services.show', array_merge($sidebarRouteParams, ['modal' => 'component-wait']));
    $openActivityUrl = route('services.show', array_merge($sidebarRouteParams, ['modal' => 'activity']));
    $openPickupUrl = route('services.show', array_merge($sidebarRouteParams, ['modal' => 'pickup']));

    $isNonModalStatusError = $errors->status->any() && old('_status_modal') !== 'component_wait';
    $manualStatusValues = array_map(static fn (ServiceStatus $s): string => $s->value, $manualStatuses);
    $manualStatusLabels = [];
    foreach ($manualStatuses as $ms) {
        $manualStatusLabels[$ms->value] = StatusLabel::text($ms);
    }

    $initialManualStatus = $isNonModalStatusError ? (string) old('status', '') : '';
    if (! in_array($initialManualStatus, $manualStatusValues, true)) {
        $initialManualStatus = '';
    }
    $initialManualNote = $isNonModalStatusError ? (string) old('note', '') : '';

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
    @if ($canShowOfficeStatusBlock)
        <div class="side-block">
            @if (! $isSidebarTerminal)
                <h3>Perbarui Status</h3>

                @if ($isNonModalStatusError)
                    <p class="error-text" role="alert">{{ $errors->status->first() }}</p>
                @endif

                <form
                    class="form-grid compact-form"
                    method="POST"
                    action="{{ route('services.status.update', $service) }}"
                    x-data="manualStatusForm({
                        serviceCode: @js($service->service_code),
                        status: @js($initialManualStatus),
                        allowedStatuses: @js($manualStatusValues),
                        statusLabels: @js($manualStatusLabels),
                    })"
                    @submit="handleSubmit($event)"
                >
                    @csrf
                    @if ($backUrl !== BackUrl::DEFAULT_SERVICES_PATH)
                        <input type="hidden" name="back" value="{{ $backUrl }}">
                    @endif

                    <label>Status Baru
                        <select
                            aria-label="Status baru"
                            name="status"
                            x-model="status"
                        >
                            <option value="">Action administratif</option>
                            @foreach ($manualStatuses as $manualStatus)
                                <option
                                    value="{{ $manualStatus->value }}"
                                    @selected($initialManualStatus === $manualStatus->value)
                                >{{ StatusLabel::text($manualStatus) }}</option>
                            @endforeach
                        </select>
                    </label>

                    <label>Catatan
                        <textarea name="note">{{ $initialManualNote }}</textarea>
                    </label>

                    <button
                        class="danger-button"
                        type="submit"
                        :disabled="!isAllowed"
                    >Perbarui Status</button>
                </form>
            @else
                <h3>Tindak Lanjut</h3>

                @if ($isNonModalStatusError)
                    <p class="error-text" role="alert">{{ $errors->status->first() }}</p>
                @endif
            @endif

            @if ($service->status === ServiceStatus::PROSES || $isClaimInProgress || $canMarkReady || $canPickup)
                <div class="side-actions">
                    @if ($service->status === ServiceStatus::PROSES)
                        <a
                            aria-controls="component-wait-modal"
                            aria-haspopup="dialog"
                            class="secondary-button"
                            href="{{ $openComponentWaitUrl }}"
                            @click.prevent="$dispatch('open-modal', 'component-wait-modal')"
                        >Menunggu Komponen</a>
                    @endif

                    @if ($isClaimInProgress)
                        <a
                            aria-controls="activity-modal"
                            aria-haspopup="dialog"
                            class="secondary-button"
                            href="{{ $openActivityUrl }}"
                            @click.prevent="$dispatch('open-modal', 'activity-modal')"
                        >
                            <x-icon name="Camera" :size="14" />
                            Tambah Aktivitas Claim
                        </a>

                        <form
                            method="POST"
                            action="{{ route('services.status.update', $service) }}"
                            x-data="confirmSubmit({
                                eyebrow: @js($service->service_code),
                                title: 'Tandai claim garansi selesai?',
                                message: 'Gunakan setelah perangkat kembali dari service center. Status berubah menjadi SELESAI, lalu tandai siap diambil untuk pelanggan.',
                                confirmLabel: 'Ya, Selesai',
                                tone: 'primary',
                            })"
                            @submit="handleSubmit($event)"
                        >
                            @csrf
                            @if ($backUrl !== BackUrl::DEFAULT_SERVICES_PATH)
                                <input type="hidden" name="back" value="{{ $backUrl }}">
                            @endif
                            <input type="hidden" name="status" value="{{ ServiceStatus::SELESAI->value }}">
                            <input type="hidden" name="note" value="{{ ProgressService::DEFAULT_CLAIM_DONE_NOTE }}">
                            <button class="primary-button full-button" type="submit">Tandai Selesai (kembali dari service center)</button>
                        </form>
                    @endif

                    @if ($canMarkReady)
                        <form
                            method="POST"
                            action="{{ route('services.ready-for-pickup', $service) }}"
                            x-data="confirmSubmit({
                                eyebrow: @js($service->service_code),
                                title: 'Tandai siap diambil?',
                                message: 'Status tiket berubah menjadi Menunggu Diambil dan pelanggan akan melihatnya di halaman tracking.',
                                confirmLabel: 'Ya, Siap Diambil',
                                tone: 'primary',
                            })"
                            @submit="handleSubmit($event)"
                        >
                            @csrf
                            @if ($backUrl !== BackUrl::DEFAULT_SERVICES_PATH)
                                <input type="hidden" name="back" value="{{ $backUrl }}">
                            @endif
                            <button class="secondary-button full-button" type="submit">Tandai Siap Diambil</button>
                        </form>
                    @endif

                    @if ($canPickup)
                        @if ($pickupBlockedByPayment)
                            <button class="primary-button full-button" disabled type="button">Serahkan Perangkat</button>
                            <p class="pickup-hint is-blocked">Sisa tagihan {{ Format::rupiah($financialSummary->remaining) }}. Lunasi dulu sebelum menyerahkan perangkat.</p>
                        @else
                            <a
                                aria-controls="pickup-modal"
                                aria-haspopup="dialog"
                                class="primary-button full-button"
                                href="{{ $openPickupUrl }}"
                                @click.prevent="$dispatch('open-modal', 'pickup-modal')"
                            >Serahkan Perangkat</a>
                            @if ($noCharge)
                                <p class="pickup-hint">Tanpa biaya, perangkat dapat langsung diserahkan.</p>
                            @endif
                        @endif
                    @endif
                </div>
            @endif
        </div>
    @endif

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

    @if ($service->status === ServiceStatus::DIAMBIL)
        <div class="side-block service-review-block">
            <h3>Ulasan Pelanggan</h3>
            @if ($service->review)
                @php
                    $resolutionBadge = ReviewMeta::resolutionBadge($service->review->resolution);
                    $adminServiceBadge = ReviewMeta::adminServiceBadge($service->review->admin_service);
                @endphp
                <div class="service-review-body">
                    <div class="service-review-score">
                        <x-star-rating :rating="$service->review->rating" :size="16" />
                        <strong>{{ $service->review->rating }}/5 · {{ ReviewMeta::ratingLabel($service->review->rating) }}</strong>
                    </div>
                    @if ($resolutionBadge !== null)
                        <div class="service-review-resolution">
                            <span>Masalah perangkat</span>
                            <span class="choice-badge tone-{{ $resolutionBadge['tone'] }}">{{ $resolutionBadge['label'] }}</span>
                        </div>
                    @endif
                    @if ($adminServiceBadge !== null)
                        <div class="service-review-resolution">
                            <span>Pelayanan admin</span>
                            <span class="choice-badge tone-{{ $adminServiceBadge['tone'] }}">{{ $adminServiceBadge['label'] }}</span>
                        </div>
                    @endif
                    <p>{{ $service->review->comment ? '“'.$service->review->comment.'”' : 'Tanpa komentar.' }}</p>
                    <small>{{ Format::dateText($service->review->created_at) }} · via tracking</small>
                </div>
            @else
                <p class="muted">Pelanggan belum memberikan ulasan.</p>
            @endif
        </div>
    @endif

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
                @if ($backUrl !== BackUrl::DEFAULT_SERVICES_PATH)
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

            @if ($isAssignedTechnician && $isNonModalStatusError)
                <p class="error-text" role="alert">{{ $errors->status->first() }}</p>
            @endif

            @if ($isAssignedTechnician && $service->status === ServiceStatus::MASUK)
                <form
                    class="side-actions"
                    method="POST"
                    action="{{ route('services.start-check', $service) }}"
                >
                    @csrf
                    @if ($backUrl !== BackUrl::DEFAULT_SERVICES_PATH)
                        <input type="hidden" name="back" value="{{ $backUrl }}">
                    @endif
                    <button class="primary-button full-button" type="submit">Mulai Pemeriksaan</button>
                </form>
            @endif

            @if ($isAssignedTechnician && count($technicianProgressStatuses) > 0)
                <form
                    class="form-grid compact-form"
                    method="POST"
                    action="{{ route('services.status.update', $service) }}"
                    x-data="technicianProgressForm({ serviceCode: @js($service->service_code) })"
                >
                    @csrf
                    @if ($backUrl !== BackUrl::DEFAULT_SERVICES_PATH)
                        <input type="hidden" name="back" value="{{ $backUrl }}">
                    @endif
                    <input type="hidden" name="status" value="" x-ref="confirmedStatus" disabled>

                    @foreach ($technicianProgressStatuses as $progressStatus)
                        @if ($progressStatus === ServiceStatus::MENUNGGU_SPAREPART)
                            <a
                                aria-controls="component-wait-modal"
                                aria-haspopup="dialog"
                                class="secondary-button full-button"
                                href="{{ $openComponentWaitUrl }}"
                                @click.prevent="$dispatch('open-modal', 'component-wait-modal')"
                            >Menunggu Komponen</a>
                        @elseif ($progressStatus === ServiceStatus::PROSES)
                            <button
                                class="secondary-button full-button"
                                name="status"
                                value="{{ ServiceStatus::PROSES->value }}"
                                type="submit"
                            >Lanjutkan Pengerjaan</button>
                        @elseif ($progressStatus === ServiceStatus::SELESAI)
                            @if ($workActivities->isEmpty())
                                <button
                                    class="secondary-button full-button"
                                    disabled
                                    type="button"
                                >Tandai Selesai</button>
                            @else
                                <button
                                    class="secondary-button full-button"
                                    name="status"
                                    value="{{ ServiceStatus::SELESAI->value }}"
                                    type="submit"
                                    @click="confirmFinish($event)"
                                >Tandai Selesai</button>
                            @endif
                        @endif
                    @endforeach

                    @if ($workActivities->isEmpty() && $service->status === ServiceStatus::PROSES)
                        <small class="muted">Tambahkan minimal satu aktivitas dengan foto sebelum menandai selesai.</small>
                    @endif

                    <input
                        name="note"
                        type="text"
                        placeholder="Catatan progress optional"
                        value="{{ $initialManualNote }}"
                    >
                </form>
            @endif
        </div>
    @endif
</aside>
