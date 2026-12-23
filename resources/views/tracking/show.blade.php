@extends('layouts.guest', ['wrapperClass' => 'tracking-page'])

@section('title', 'Lacak Servis')

@php
    use App\Services\PublicTrackingService;
    use App\Support\Format;

    $businessInfo = $tracking['business'] ?? $business ?? [
        'name' => config('business.name', 'E-Service TPWF'),
        'phone' => config('business.phone', ''),
        'email' => config('business.email', ''),
        'website' => config('business.website', ''),
        'address' => config('business.address', ''),
    ];

    $stepStatuses = array_column(PublicTrackingService::PUBLIC_STEPS, 'status');
    $showPaymentNoteLink = $tracking !== null
        && in_array($tracking['status'], ['SELESAI', 'MENUNGGU_DIAMBIL', 'DIAMBIL'], true);
@endphp

@section('content')
    <section class="tracking-shell" x-data="{}">
        @if ($tracking === null)
            <div class="tracking-header">
                <img alt="" aria-hidden="true" class="tracking-brand-mark" src="{{ asset('images/brand-mark.svg') }}">
                <p class="eyebrow">Lacak Servis</p>
                <h1>Status Perangkat Anda</h1>
                <form
                    class="tracking-form tracking-search-form"
                    method="GET"
                    action="{{ route('tracking.index') }}"
                >
                    <input type="hidden" name="lookup" value="1">
                    <input
                        aria-label="Kode service"
                        name="service_code"
                        placeholder="Kode service, contoh SRV-2026-0001"
                        value="{{ $searchCode }}"
                    >
                    <input
                        aria-label="Nomor HP pelanggan"
                        name="phone"
                        placeholder="Nomor HP pelanggan"
                        value="{{ $searchPhone }}"
                    >
                    <button class="primary-button icon-button" type="submit">
                        <x-icon name="Search" :size="16" />
                        Lacak
                    </button>
                </form>
            </div>
        @endif

        @if ($error !== '')
            <p class="error-text" role="alert">{{ $error }}</p>
        @endif

        @if (session('status'))
            <p class="success-text" role="status">{{ session('status') }}</p>
        @endif

        @if ($tracking !== null)
            @php
                $deviceTitle = trim(implode(' ', array_filter([
                    $tracking['deviceType'] ?? '',
                    $tracking['brand'] ?? '',
                    $tracking['model'] ?? '',
                ])));
                $proposal = $tracking['pendingProposal'] ?? null;
                $canDecideNow = $hasValidToken
                    && ! empty($tracking['canCustomerDecide'])
                    && is_array($proposal);
            @endphp

            <div class="tracking-result">
                <div class="tracking-ticket-card">
                    <div class="tracking-ticket-head">
                        <div class="tracking-ticket-title">
                            <span class="tracking-label">Tiket Servis</span>
                            <h2>{{ $tracking['serviceCode'] }}</h2>
                        </div>
                        <span class="status-badge status-{{ strtolower($tracking['status']) }}">
                            {{ PublicTrackingService::publicStatusText($tracking['status']) }}
                        </span>
                    </div>

                    <div class="tracking-ticket-device">
                        <strong>{{ $deviceTitle }}</strong>
                        <span>{{ $tracking['customerName'] }}</span>
                    </div>

                    <div class="tracking-ticket-complaint">
                        <span class="tracking-label">Keluhan</span>
                        <p>{{ $tracking['complaint'] }}</p>
                    </div>

                    <dl class="tracking-ticket-dates">
                        <div>
                            <dt>Diterima</dt>
                            <dd>{{ Format::dateText($tracking['receivedAt']) }}</dd>
                        </div>
                        <div>
                            <dt>Estimasi selesai</dt>
                            <dd>{{ $tracking['estimatedCompletion'] ? Format::dateText($tracking['estimatedCompletion']) : 'Menunggu pemeriksaan' }}</dd>
                        </div>
                    </dl>
                </div>

                <div class="tracking-card tracking-progress-card">
                    <div class="tracking-progress-head">
                        <h3>Progress Perbaikan</h3>
                        <span>{{ $progressPercent }}% selesai</span>
                    </div>
                    <span aria-hidden="true" class="tracking-progress-bar">
                        <span style="width: {{ $progressPercent }}%"></span>
                    </span>

                    <div class="tracking-step-list">
                        @foreach (PublicTrackingService::PUBLIC_STEPS as $index => $step)
                            @php
                                $active = $index <= $currentStepIndex;
                                $isCurrent = $index === $currentStepIndex && $progressPercent < 100;
                                $isPassed = $active && ($index < $currentStepIndex || $progressPercent >= 100);
                                $exactTimeline = null;
                                foreach ($tracking['timeline'] as $timelineItem) {
                                    if (($timelineItem['status'] ?? '') === $step['status']) {
                                        $exactTimeline = $timelineItem;
                                        break;
                                    }
                                }
                                $mappedActivityType = PublicTrackingService::ACTIVITY_TYPE_BY_STEP[$step['status']] ?? null;
                                $stepActivities = $mappedActivityType !== null
                                    ? array_values(array_filter(
                                        $tracking['activities'],
                                        static fn (array $act): bool => ($act['activityType'] ?? '') === $mappedActivityType,
                                    ))
                                    : [];
                            @endphp
                            <div class="tracking-step{{ $active ? ' active' : '' }}{{ $isCurrent ? ' is-current' : '' }}">
                                <span class="tracking-step-dot">
                                    @if ($isPassed)
                                        <x-icon name="Check" :size="14" />
                                    @else
                                        {{ $index + 1 }}
                                    @endif
                                </span>
                                <div>
                                    <strong>{{ $step['label'] }}</strong>
                                    @if ($index === $currentStepIndex && $currentStatusNote !== null)
                                        <p>
                                            <span class="status-badge status-{{ strtolower($tracking['status']) }}">
                                                {{ PublicTrackingService::publicStatusText($tracking['status']) }}
                                            </span>
                                            {{ $currentStatusNote }}
                                        </p>
                                    @else
                                        <p>{{ $exactTimeline['note'] ?? ($active ? 'Status sudah dilewati.' : 'Menunggu proses berikutnya.') }}</p>
                                    @endif

                                    @if ($exactTimeline !== null)
                                        <small>{{ Format::dateText($exactTimeline['createdAt'] ?? null) }}</small>
                                    @endif

                                    @if ($step['status'] === 'MENUNGGU_PERSETUJUAN' && $canDecideNow)
                                        <div class="tracking-approval-card">
                                            <h4>Konfirmasi Pengajuan Servis</h4>
                                            <div class="tracking-approval-meta">
                                                <span>
                                                    Estimasi selesai
                                                    <strong>{{ Format::dateText($proposal['estimatedCompletion'] ?? null) }}</strong>
                                                </span>
                                                <span>
                                                    Total jasa
                                                    <strong>{{ Format::rupiah((int) ($proposal['totalServiceCost'] ?? 0)) }}</strong>
                                                </span>
                                            </div>

                                            <div class="tracking-approval-detail">
                                                <strong>Diagnosis</strong>
                                                @forelse ($proposal['diagnoses'] ?? [] as $diag)
                                                    <p>{{ $diag['diagnosis'] }}{{ ! empty($diag['recommended_action']) ? ': '.$diag['recommended_action'] : '' }}</p>
                                                @empty
                                                    <p>Tidak ada catatan diagnosis.</p>
                                                @endforelse

                                                <strong>Komponen yang dibutuhkan</strong>
                                                @forelse ($proposal['components'] ?? [] as $comp)
                                                    <p>{{ $comp['item_name'] }} × {{ $comp['qty'] }}{{ ! empty($comp['description']) ? ' ('.$comp['description'].')' : '' }}</p>
                                                @empty
                                                    <p>Tidak ada komponen tercatat.</p>
                                                @endforelse
                                                <small>Harga komponen tidak termasuk; transaksi komponen ditangani terpisah di kasir.</small>

                                                <strong>Jasa</strong>
                                                @foreach ($proposal['serviceFees'] ?? [] as $fee)
                                                    <p>{{ $fee['item_name'] }} × {{ $fee['qty'] }}: {{ Format::rupiah((int) ($fee['subtotal'] ?? 0)) }}</p>
                                                @endforeach
                                            </div>

                                            @if ($errors->approval->any())
                                                <p class="error-text" role="alert">{{ $errors->approval->first() }}</p>
                                            @endif

                                            <form
                                                method="POST"
                                                action="{{ route('tracking.approval', ['serviceCode' => $tracking['serviceCode']]) }}"
                                                x-data="trackingDecisionForm({ serviceCode: @js($tracking['serviceCode']) })"
                                            >
                                                @csrf
                                                <input type="hidden" name="token" value="{{ $validToken }}">
                                                <input type="hidden" name="status" value="" x-ref="confirmedDecision" disabled>

                                                <label>Catatan pelanggan optional
                                                    <textarea
                                                        name="note"
                                                        placeholder="Tambahkan catatan jika diperlukan"
                                                    >{{ old('note') }}</textarea>
                                                </label>

                                                <div class="tracking-approval-actions">
                                                    <button
                                                        class="danger-button"
                                                        name="status"
                                                        value="REJECTED"
                                                        type="submit"
                                                        :disabled="decisionSaving"
                                                        @click="confirmDecision($event, 'REJECTED')"
                                                    >Tolak Pengajuan</button>
                                                    <button
                                                        class="primary-button"
                                                        name="status"
                                                        value="APPROVED"
                                                        type="submit"
                                                        :disabled="decisionSaving"
                                                        @click="confirmDecision($event, 'APPROVED')"
                                                        x-text="decisionSaving ? 'Menyimpan...' : 'Setujui / ACC'"
                                                    >Setujui / ACC</button>
                                                </div>
                                            </form>
                                        </div>
                                    @endif

                                    @if ($step['status'] === 'DIAMBIL' && $showPaymentNoteLink)
                                        <div class="tracking-payment-link-row">
                                            <button
                                                class="tracking-payment-link"
                                                type="button"
                                                @click="$dispatch('open-modal', 'tracking-payment-modal')"
                                            >Lihat Nota Pembayaran</button>
                                        </div>
                                    @endif

                                    @if (count($stepActivities) > 0)
                                        <div class="tracking-activity-list">
                                            @foreach ($stepActivities as $activity)
                                                @php
                                                    $durationLabel = Format::durationText($activity['durationMinutes'] ?? null);
                                                @endphp
                                                <article class="tracking-activity-item">
                                                    <strong>{{ $activity['note'] }}</strong>
                                                    @if ($durationLabel !== '')
                                                        <span class="tracking-activity-duration">Durasi pengerjaan: {{ $durationLabel }}</span>
                                                    @endif
                                                    <small>{{ Format::dateText($activity['createdAt'] ?? null) }}</small>

                                                    @if (! empty($activity['photos']))
                                                        <div class="tracking-photo-grid">
                                                            @foreach ($activity['photos'] as $photo)
                                                                <button
                                                                    type="button"
                                                                    @click="$dispatch('open-photo-preview', { url: @js($photo['url']), note: @js($activity['note']) })"
                                                                >
                                                                    <img alt="Foto {{ $activity['note'] }}" src="{{ $photo['url'] }}">
                                                                </button>
                                                            @endforeach
                                                        </div>
                                                    @endif
                                                </article>
                                            @endforeach
                                        </div>
                                    @endif
                                </div>
                            </div>
                        @endforeach
                    </div>
                </div>

                @if ($tracking['status'] === 'DIAMBIL')
                    @include('tracking.partials._review-card')
                @endif

                <details class="tracking-card tracking-log-disclosure">
                    <summary>
                        <span>
                            <strong>Log Aktivitas</strong>
                            <small>{{ count($tracking['timeline']) }} pembaruan status</small>
                        </span>
                        <x-icon name="ChevronDown" class="tracking-log-chevron" :size="18" />
                    </summary>
                    <div class="tracking-log-list">
                        @foreach ($tracking['timeline'] as $item)
                            @php
                                $logDuration = Format::durationText($item['durationMinutes'] ?? null);
                            @endphp
                            <div class="tracking-log-item">
                                <span class="status-badge status-{{ strtolower($item['status']) }}">
                                    {{ PublicTrackingService::publicStatusText($item['status']) }}
                                </span>
                                <div>
                                    <strong>{{ $item['note'] ?: 'Status diperbarui' }}</strong>
                                    @if ($logDuration !== '')
                                        <span class="tracking-log-duration">Estimasi menunggu: {{ $logDuration }}</span>
                                    @endif
                                    <small>{{ Format::dateText($item['createdAt'] ?? null) }}</small>
                                </div>
                            </div>
                        @endforeach
                    </div>
                </details>

                <div
                    class="tracking-actions"
                    x-data="trackingFloatingActions()"
                    :class="{ 'is-hidden': actionsHidden }"
                >
                    <a class="secondary-button" href="{{ route('tracking.index') }}">Lacak Tiket Lain</a>
                    <a
                        class="whatsapp-button tracking-whatsapp"
                        href="{{ $tracking['whatsappUrl'] }}"
                        rel="noopener noreferrer"
                        target="_blank"
                    >
                        <x-icon name="MessageCircle" :size="16" />
                        Hubungi Admin via WhatsApp
                    </a>
                </div>
            </div>

            @if ($showPaymentNoteLink)
                @include('tracking.partials._payment-summary-modal')
            @endif

            <dialog
                class="modal-layer"
                aria-label="Pratinjau foto aktivitas servis"
                tabindex="-1"
                x-data="photoLightbox()"
                x-ref="dialog"
                @open-photo-preview.window="show($event.detail)"
                @keydown.escape.prevent.stop="hide()"
            >
                <div class="photo-lightbox" @mousedown.self="hide()">
                    <button
                        aria-label="Tutup foto"
                        class="photo-lightbox-close"
                        data-autofocus
                        type="button"
                        @click="hide()"
                    >
                        <x-icon name="X" :size="20" />
                    </button>
                    <div class="photo-lightbox-content">
                        <img alt="Pratinjau aktivitas servis" :src="url">
                        <div class="photo-lightbox-note" x-cloak x-show="note !== ''">
                            <strong>Catatan checkpoint</strong>
                            <p x-text="note"></p>
                        </div>
                    </div>
                </div>
            </dialog>
        @endif

        <footer class="tracking-business-footer">
            <strong>{{ $businessInfo['name'] }}</strong>
            <span>{{ implode(' · ', array_filter([$businessInfo['phone'] ?? '', $businessInfo['address'] ?? ''])) }}</span>
        </footer>
    </section>
@endsection
