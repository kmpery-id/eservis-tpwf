@extends('layouts.app')

@section('title', $service->service_code)

@php
    use App\Enums\ServiceStatus;
    use App\Support\Format;

    $ownerName = (string) ($service->creator?->name ?? '');
    $shouldPollApproval = $isOffice && $service->status === ServiceStatus::MENUNGGU_PERSETUJUAN;
@endphp

@section('content')
    <section
        class="page-stack service-detail-page"
        x-data="{}"
    >
        <div class="page-heading compact-page-heading">
            <div>
                <x-breadcrumbs :items="[
                    ['label' => 'Dashboard', 'href' => route('dashboard')],
                    ['label' => 'Tiket Servis', 'href' => $backUrl],
                    ['label' => $service->service_code],
                ]" />
                <h2>Detail Tiket</h2>
            </div>
            <a class="icon-button" data-page-slide="pop" href="{{ $backUrl }}" title="Kembali">
                <x-icon name="ArrowLeft" :size="17" />
                Kembali
            </a>
        </div>

        @if (session('status'))
            <div class="success-text service-flash-status" role="status">
                <span>{{ session('status') }}</span>
                @if ($isOffice && session('intake_receipt_url'))
                    <a
                        class="table-link"
                        href="{{ session('intake_receipt_url') }}"
                        rel="noopener noreferrer"
                        target="_blank"
                    >Cetak tanda terima</a>
                @endif
            </div>
        @endif

        @if (! $canTransfer && $errors->transfer->any())
            <p class="error-text" role="alert">{{ $errors->transfer->first() }}</p>
        @endif

        @if ($errors->diagnosis->any() && ! in_array(old('_diagnosis_form'), ['create', 'edit'], true))
            <p class="error-text" role="alert">{{ $errors->diagnosis->first() }}</p>
        @endif

        @if ($errors->status->any() && ! $canShowOfficeStatusBlock && ! $isAssignedTechnician && ! $openComponentWaitModal)
            <p class="error-text" role="alert">{{ $errors->status->first() }}</p>
        @endif

        @if ($errors->activity->any() && ! $openActivityModal)
            <p class="error-text" role="alert">{{ $errors->activity->first() }}</p>
        @endif

        @if ($errors->pickup->any() && ! $openPickupModal)
            <p class="error-text" role="alert">{{ $errors->pickup->first() }}</p>
        @endif

        <div class="ticket-hero panel">
            <div>
                <div class="ticket-hero-title">
                    <h2>{{ $service->service_code }}</h2>
                    <x-status-badge :status="$service->status" />
                    @if ($isOffice)
                        <x-status-badge :status="$financialSummary->paymentStatus" />
                    @endif
                </div>
                <p>Masuk {{ Format::dateText($service->received_at) }}</p>
            </div>
            <div class="ticket-hero-meta">
                @if ($isOffice)
                    <div class="ticket-hero-actions">
                        <a
                            class="secondary-button icon-button"
                            href="{{ route('services.receipt', $service) }}"
                            rel="noopener noreferrer"
                            target="_blank"
                        >
                            <x-icon name="Printer" :size="16" />
                            Tanda Terima
                        </a>
                        <button
                            aria-controls="wa-contact-modal"
                            aria-haspopup="dialog"
                            class="whatsapp-button icon-button"
                            data-bubble-trigger="wa-contact-modal"
                            type="button"
                            @click="$dispatch('open-modal', 'wa-contact-modal')"
                        >
                            <x-icon name="MessageCircle" :size="16" />
                            WhatsApp
                        </button>
                        <a
                            class="secondary-button icon-button"
                            href="{{ $trackingUrl }}"
                            rel="noopener noreferrer"
                            target="_blank"
                        >
                            <x-icon name="ExternalLink" :size="16" />
                            Lihat Tracking
                        </a>
                        <button
                            aria-controls="tracking-qr-modal"
                            aria-haspopup="dialog"
                            class="secondary-button icon-button"
                            data-bubble-trigger="tracking-qr-modal"
                            type="button"
                            @click="$dispatch('open-modal', 'tracking-qr-modal')"
                        >
                            <x-icon name="QrCode" :size="16" />
                            QR Tracking
                        </button>
                        @if ($canShowApprovalButton)
                            <button
                                aria-controls="approval-modal"
                                aria-haspopup="dialog"
                                class="primary-button icon-button"
                                data-bubble-trigger="approval-modal"
                                type="button"
                                @click="$dispatch('open-modal', 'approval-modal')"
                            >
                                <x-icon name="ClipboardCheck" :size="16" />
                                Approval
                            </button>
                        @endif
                    </div>
                @endif
            </div>
        </div>

        @if ($isReadOnlyAdmin)
            <div class="ticket-owner-notice is-readonly" role="status">
                <strong>Hanya lihat.</strong> Tiket ini ditangani <b>{{ $ownerName !== '' ? $ownerName : 'admin lain' }}</b>. Hanya {{ $ownerName !== '' ? $ownerName : 'admin penerima' }} atau Kepala Toko yang dapat melanjutkan prosesnya.
            </div>
        @elseif ($isContinuingForOwner)
            <div class="ticket-owner-notice is-continuing" role="status">
                <strong>Anda melanjutkan tiket milik {{ $ownerName }}.</strong> Setiap aktivitas akan tercatat sebagai "{{ $ownerName }} (dilanjutkan Kepala Toko: {{ $currentUser->name }})", dan performa tetap masuk ke {{ $ownerName }}.
            </div>
        @endif

        <div class="ticket-workspace">
            <div class="ticket-layout">
                <div class="panel ticket-info-panel compact-ticket-summary">
                    <div class="info-section">
                        <h3>Informasi Pelanggan</h3>
                        <dl class="detail-list two-up-list">
                            <div class="detail-field">
                                <dt>Nama</dt>
                                <dd>{{ $service->customer->name }}</dd>
                            </div>
                            <div class="detail-field">
                                <dt>Telepon</dt>
                                <dd>{{ $service->customer->phone }}</dd>
                            </div>
                            <div class="detail-field span-full">
                                <dt>Alamat</dt>
                                <dd>{{ $service->customer->address ?: '-' }}</dd>
                            </div>
                        </dl>
                    </div>

                    <div class="info-section">
                        <h3>Informasi Perangkat</h3>
                        <dl class="detail-list three-up-list">
                            <div class="detail-field">
                                <dt>Jenis</dt>
                                <dd>{{ $service->device->device_type }}</dd>
                            </div>
                            <div class="detail-field">
                                <dt>Merk</dt>
                                <dd>{{ $service->device->brand }}</dd>
                            </div>
                            <div class="detail-field">
                                <dt>Model</dt>
                                <dd>{{ $service->device->model }}</dd>
                            </div>
                            <div class="detail-field">
                                <dt>Serial Number</dt>
                                <dd>{{ $service->device->serial_number ?: '-' }}</dd>
                            </div>
                            <div class="detail-field">
                                <dt>Kelengkapan</dt>
                                <dd>{{ $service->accessories ?: '-' }}</dd>
                            </div>
                            <div class="detail-field span-full">
                                <dt>Keluhan Pelanggan</dt>
                                <dd>{{ $service->complaint }}</dd>
                            </div>
                        </dl>
                    </div>

                    @include('services.partials._status-timeline')
                </div>

                @include('services.partials._sidebar')
            </div>

            @if ($isTechnician)
                @include('services.partials._diagnosis-panel')
            @endif

            @if ($isTechnician || $isClaimTicket)
                @include('services.partials._activity-panel')
            @endif

            @if ($isOffice)
                @include('services.partials._estimate-panel')
                @include('services.partials._payment-panel')
                @include('services.partials._whatsapp-panel')
            @endif
        </div>

        @if ($isOffice)
            @include('services.partials._tracking-qr-modal')
            @include('services.partials._whatsapp-contact-modal')
        @endif

        @if ($shouldPollApproval)
            <div
                aria-hidden="true"
                x-data="approvalStatusPoller({
                    pollUrl: @js(route('services.status-poll', $service)),
                    initialStatus: @js($service->status->value),
                    intervalMs: 15000,
                })"
            ></div>
        @endif

        @if ($canShowApprovalButton)
            @include('services.partials._approval-modal')
        @endif

        @if ($canRecordPayment)
            @include('services.partials._payment-modal')
        @endif

        @if ($canOpenComponentWait)
            @include('services.partials._component-wait-modal')
        @endif

        @if ($canAddWorkActivity)
            @include('services.partials._activity-modal')
        @endif

        @if ($canPickup)
            @include('services.partials._pickup-modal')
        @endif

        <dialog
            class="modal-layer"
            aria-label="Pratinjau dokumentasi servis"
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
                    <img alt="Pratinjau dokumentasi servis" :src="url">
                    <div class="photo-lightbox-note" x-cloak x-show="note !== ''">
                        <strong>Catatan checkpoint</strong>
                        <p x-text="note"></p>
                    </div>
                </div>
            </div>
        </dialog>
    </section>
@endsection
