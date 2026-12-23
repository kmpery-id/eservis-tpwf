@extends('layouts.app')

@section('title', 'Pratinjau Komponen UI')

@section('content')
    <div class="page-stack" x-data="{ activeTab: 'semua', confirmResult: 'Belum ada aksi.' }">
        <x-breadcrumbs :items="[
            ['label' => 'Dashboard', 'href' => url('/dashboard')],
            ['label' => 'Pratinjau UI'],
        ]" />

        <div class="page-heading">
            <div>
                <p class="eyebrow">Pengembangan Lokal &bull; Tema Coral</p>
                <h2>Pratinjau Shell UI &amp; Komponen Dasar</h2>
            </div>
            <div class="dev-ui-chip-row">
                @foreach (['KEPALA_TOKO' => 'Kepala Toko', 'ADMIN_SERVICE' => 'Admin Service', 'TEKNISI' => 'Teknisi'] as $roleCode => $roleName)
                    <a
                        href="{{ url('/dev/ui?role=' . $roleCode) }}"
                        class="{{ $currentUser->role->value === $roleCode ? 'primary-button' : 'secondary-button' }}"
                    >
                        {{ $roleName }}
                    </a>
                @endforeach
            </div>
        </div>

        <section class="panel">
            <div class="section-title">
                <h2>Status Badge ({{ count($statusLabels) }} status)</h2>
                <span class="muted">Semua label dari StatusLabel</span>
            </div>
            <div class="dev-ui-chip-row" style="margin-top: 10px;">
                @foreach (array_keys($statusLabels) as $code)
                    <x-status-badge :status="$code" />
                @endforeach
            </div>
        </section>

        <section class="panel">
            <div class="section-title">
                <h2>Segmented Tabs</h2>
                <span class="muted">Tab aktif: <strong x-text="activeTab"></strong></span>
            </div>
            <div style="margin-top: 10px;">
                <x-segmented-tabs
                    x-model="activeTab"
                    aria-label="Contoh filter antrean"
                    id-prefix="demo-tab"
                    panel-id="demo-tab-panel"
                    size="sm"
                    :tabs="[
                        ['id' => 'semua', 'label' => 'Semua Tiket', 'count' => 24],
                        ['id' => 'periksa', 'label' => 'Sedang Diperiksa', 'count' => 6],
                        ['id' => 'persetujuan', 'label' => 'Menunggu Persetujuan', 'count' => 4],
                        ['id' => 'selesai', 'label' => 'Siap Diambil', 'count' => 8],
                    ]"
                />
            </div>
            <div id="demo-tab-panel" role="tabpanel" class="muted" style="margin-top: 10px;">
                Menampilkan pratinjau panel untuk tab <strong x-text="activeTab"></strong>.
            </div>
        </section>

        <div class="two-column">
            <section class="panel">
                <div class="section-title">
                    <h2>Tombol, Modal &amp; Konfirmasi</h2>
                </div>
                <div class="dev-ui-chip-row" style="margin-top: 10px;">
                    <button
                        type="button"
                        class="primary-button"
                        @click="$dispatch('open-modal', 'demo-modal-basic')"
                    >
                        <x-icon name="Plus" :size="16" />
                        Buka Modal Biasa
                    </button>
                    <button
                        type="button"
                        class="secondary-button"
                        @click="$dispatch('open-modal', 'demo-modal-brand')"
                    >
                        Modal Brand Head
                    </button>
                    <button
                        type="button"
                        class="secondary-button"
                        @click="$store.confirm.ask({
                            eyebrow: 'Konfirmasi Aksi',
                            title: 'Ajukan estimasi biaya?',
                            message: 'Pelanggan akan melihat rincian estimasi servis ini.',
                            confirmLabel: 'Ya, ajukan',
                            tone: 'primary'
                        }).then(ok => confirmResult = ok ? 'Disetujui (primary)' : 'Dibatalkan (primary)')"
                    >
                        Confirm Primary
                    </button>
                    <button
                        type="button"
                        class="danger-button"
                        @click="$store.confirm.ask({
                            eyebrow: 'Tindakan Berbahaya',
                            title: 'Nonaktifkan akun ini?',
                            message: 'Akun ini tidak akan bisa masuk sampai diaktifkan kembali.',
                            confirmLabel: 'Nonaktifkan',
                            tone: 'danger'
                        }).then(ok => confirmResult = ok ? 'Dikonfirmasi (danger)' : 'Dibatalkan (danger)')"
                    >
                        Confirm Danger
                    </button>
                    <button type="button" class="whatsapp-button">
                        <x-icon name="MessageCircle" :size="16" />
                        WhatsApp
                    </button>
                </div>
                <p class="muted" style="margin-top: 10px;">
                    Hasil dialog konfirmasi: <strong x-text="confirmResult"></strong>
                </p>
            </section>

            <section class="panel">
                <div class="section-title">
                    <h2>Star Rating</h2>
                </div>
                <div class="form-grid" style="margin-top: 10px;">
                    <div class="dev-ui-chip-row">
                        <span class="muted">Tampilan (4/5):</span>
                        <x-star-rating :rating="4" />
                    </div>
                    <div>
                        <x-star-rating :interactive="true" :rating="3" name="demo_rating" />
                    </div>
                </div>
            </section>
        </div>

        <section class="panel">
            <div class="section-title">
                <h2>CustomSelect, CustomDatePicker &amp; DateRangeFilter</h2>
                <span class="muted">Kontrol progresif (tetap berfungsi tanpa JS)</span>
            </div>
            <div class="form-grid intake-grid intake-service-grid" style="margin-top: 10px;">
                <label>CustomSelect
                    <x-select
                        name="demo_select"
                        aria-label="Contoh pilihan"
                        :options="['' => '-- Pilih Opsi --', 'LAPTOP' => 'Laptop', 'PC' => 'Komputer PC', 'PRINTER' => 'Printer']"
                        value="LAPTOP"
                    />
                </label>
                <label>CustomDatePicker
                    <x-date-picker
                        name="demo_date"
                        aria-label="Contoh tanggal"
                        value="2026-12-23"
                    />
                </label>
                <label>DateRangeFilter
                    <x-date-range-filter :standalone="true" />
                </label>
            </div>
        </section>

        <section class="panel">
            <div class="section-title">
                <h2>Data Table &amp; Paginasi</h2>
                <span class="muted">Contoh data fiktif</span>
            </div>

            <x-data-table :columns="['Kode Tiket', 'Pelanggan', 'Perangkat', 'Status', 'Aksi']">
                <tr class="is-row-link">
                    <td><strong>SRV-2612-001</strong></td>
                    <td>Rina Kusuma</td>
                    <td>Laptop Asus VivoBook 14</td>
                    <td><x-status-badge status="DICEK" /></td>
                    <td><a href="#detail-1" class="table-link">Detail</a></td>
                </tr>
                <tr class="is-row-link">
                    <td><strong>SRV-2612-002</strong></td>
                    <td>Hendra Pratama</td>
                    <td>MacBook Air M2</td>
                    <td><x-status-badge status="MENUNGGU_SPAREPART" /></td>
                    <td><a href="#detail-2" class="table-link">Detail</a></td>
                </tr>
                <tr class="is-row-link">
                    <td><strong>SRV-2612-003</strong></td>
                    <td>Dewi Lestari</td>
                    <td>Printer Epson L3210</td>
                    <td><x-status-badge status="SELESAI" /></td>
                    <td><a href="#detail-3" class="table-link">Detail</a></td>
                </tr>
            </x-data-table>

            {{ $paginator->links() }}

            <div class="two-column" style="margin-top: 14px;">
                <div>
                    <p class="muted">State kosong:</p>
                    <x-data-table :columns="['Kode', 'Pelanggan', 'Status']" :empty="true" />
                </div>
                <div>
                    <p class="muted">State loading (skeleton rows):</p>
                    <x-data-table :columns="['Kode', 'Pelanggan', 'Status']" :loading="true" :skeleton-rows="3" />
                </div>
            </div>
        </section>

        <section class="panel">
            <div class="section-title">
                <h2>Skeleton</h2>
                <span class="muted">Block &amp; Page Skeleton (variant dashboard)</span>
            </div>
            <div class="form-grid" style="margin-top: 10px;">
                <x-skeleton width="45%" height="14px" />
                <x-skeleton width="70%" height="12px" />
            </div>
            <div style="margin-top: 12px;">
                <x-skeleton variant="dashboard" label="Memuat pratinjau dashboard..." />
            </div>
        </section>

        <section class="panel">
            <div class="section-title">
                <h2>Ikon Fluent ({{ count($iconNames) }} ikon)</h2>
                <span class="muted">Regular &amp; Filled</span>
            </div>
            <div class="dev-ui-icon-grid">
                @foreach ($iconNames as $iconName)
                    <div class="dev-ui-icon-card">
                        <x-icon :name="$iconName" :size="18" />
                        <x-icon :name="$iconName" :filled="true" :size="18" />
                        <code>{{ $iconName }}</code>
                    </div>
                @endforeach
            </div>
        </section>

        <x-modal name="demo-modal-basic" eyebrow="Pratinjau" title="Modal Dasar">
            <p class="muted">
                Modal ini mendukung tutup lewat tombol X, klik latar belakang, atau tombol Escape.
            </p>
            <div class="form-grid" style="margin-top: 10px;">
                <label>
                    Catatan contoh
                    <input type="text" data-autofocus placeholder="Fokus otomatis ke kolom ini">
                </label>
            </div>
            <x-slot:footer>
                <button type="button" class="secondary-button" @click="$dispatch('close-modal', 'demo-modal-basic')">
                    Tutup
                </button>
                <button type="button" class="primary-button" @click="$dispatch('close-modal', 'demo-modal-basic')">
                    Simpan
                </button>
            </x-slot:footer>
        </x-modal>

        <x-modal name="demo-modal-brand" eyebrow="Intake Servis" title="Modal Varian Brand Head" :brand-head="true">
            <p class="muted">
                Varian header coral (<code>intake-modal--brand-head</code>) seperti modal Buat Tiket dan Approval Pelanggan.
            </p>
            <x-slot:footer>
                <button type="button" class="secondary-button" @click="$dispatch('close-modal', 'demo-modal-brand')">
                    Tutup
                </button>
            </x-slot:footer>
        </x-modal>
    </div>
@endsection
