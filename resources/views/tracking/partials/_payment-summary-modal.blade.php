@php
    use App\Support\Format;
    use App\Support\StatusLabel;

    $paymentSummary = $tracking['paymentSummary'];
    $businessData = $tracking['business'];
    $businessContactLine = implode(' · ', array_filter([
        $businessData['phone'] ?? '',
        $businessData['email'] ?? '',
        $businessData['website'] ?? '',
    ]));
    $deviceSummaryLabel = trim(($tracking['deviceType'] ?? '').' · '.trim(($tracking['brand'] ?? '').' '.($tracking['model'] ?? '')));
    $isPaid = ($paymentSummary['status'] ?? '') === 'LUNAS';
@endphp

<dialog
    class="modal-layer"
    id="tracking-payment-modal"
    aria-label="Ringkasan Pembayaran"
    tabindex="-1"
    x-data="modalLayer({ name: 'tracking-payment-modal', closeable: true })"
    x-ref="dialog"
    @open-modal.window="if ($event.detail === name) show()"
    @close-modal.window="if (! $event.detail || $event.detail === name) hide()"
    @keydown.escape.prevent.stop="hide()"
>
    <div class="receipt-preview" @mousedown.self="hide()">
        <div class="receipt-preview-actions print-hidden">
            <button class="primary-button" type="button" @click="window.print()">
                <x-icon name="Printer" :size="14" />
                Cetak
            </button>
            <button class="secondary-button" data-autofocus type="button" @click="hide()">Kembali</button>
        </div>

        <div class="receipt-sheet receipt-sheet-preview payment-summary-sheet receipt-document">
            <img alt="" aria-hidden="true" class="receipt-watermark" src="{{ asset('images/brand-mark.svg') }}">
            <div class="receipt-document-content">
                <header class="receipt-header">
                    <div class="receipt-brand-lockup">
                        <img alt="Logo {{ $businessData['name'] }}" class="receipt-brand-mark" src="{{ asset('images/brand-mark.svg') }}">
                        <div>
                            <h2>{{ $businessData['name'] }}</h2>
                            <p>{{ $businessData['address'] }}</p>
                            <p>{{ $businessContactLine }}</p>
                        </div>
                    </div>
                    <div class="receipt-code compact-code">
                        <span>No. Servis</span>
                        <strong>{{ $tracking['serviceCode'] }}</strong>
                    </div>
                </header>

                <h3 class="receipt-title">Ringkasan Pembayaran Servis</h3>

                <div class="receipt-field-grid payment-identity-grid">
                    <div><span>Nama Pelanggan</span><strong>{{ $tracking['customerName'] }}</strong></div>
                    <div><span>Perangkat</span><strong>{{ $deviceSummaryLabel }}</strong></div>
                    <div><span>Status Servis</span><strong>{{ StatusLabel::text($tracking['status']) }}</strong></div>
                    <div><span>Status Pembayaran</span><strong>{{ StatusLabel::text($paymentSummary['status']) }}</strong></div>
                </div>

                <div class="payment-report-body">
                    <section class="receipt-table-section">
                        <h4 class="receipt-table-title">Rincian Jasa Disetujui</h4>
                        <x-data-table
                            :columns="['Jasa', 'Qty', 'Harga', 'Subtotal']"
                            :empty="empty($paymentSummary['serviceFees'])"
                        >
                            @foreach ($paymentSummary['serviceFees'] as $fee)
                                <tr>
                                    <td>{{ $fee['itemName'] }}</td>
                                    <td>{{ $fee['qty'] }}</td>
                                    <td>{{ Format::rupiah((int) $fee['unitPrice']) }}</td>
                                    <td>{{ Format::rupiah((int) $fee['subtotal']) }}</td>
                                </tr>
                            @endforeach
                        </x-data-table>
                    </section>

                    <section class="receipt-table-section payment-components-section">
                        <h4 class="receipt-table-title">Komponen (Biaya Terpisah)</h4>
                        @if (! empty($paymentSummary['components']))
                            <x-data-table
                                :columns="['Komponen', 'Qty', 'Catatan', 'Biaya']"
                                :empty="false"
                            >
                                @foreach ($paymentSummary['components'] as $component)
                                    <tr>
                                        <td>{{ $component['itemName'] }}</td>
                                        <td>{{ $component['qty'] }}</td>
                                        <td>{{ $component['description'] ?: '-' }}</td>
                                        <td>Terpisah di Kasir</td>
                                    </tr>
                                @endforeach
                            </x-data-table>
                        @else
                            <p class="receipt-empty-row">Tidak ada komponen tambahan yang disetujui.</p>
                        @endif
                        <p class="receipt-component-note">Biaya komponen dibayar terpisah dan tidak termasuk total jasa.</p>
                    </section>

                    @if (! empty($paymentSummary['transactions']))
                        <section class="receipt-table-section payment-history-section">
                            <h4 class="receipt-table-title">Riwayat Transaksi</h4>
                            <x-data-table
                                :columns="['Tanggal', 'Jenis', 'Metode', 'Nominal']"
                                :empty="false"
                            >
                                @foreach ($paymentSummary['transactions'] as $tx)
                                    <tr>
                                        <td>{{ Format::dateText($tx['paidAt'] ?? null) }}</td>
                                        <td>{{ StatusLabel::text($tx['paymentType']) }}</td>
                                        <td>{{ StatusLabel::text($tx['paymentMethod']) }}</td>
                                        <td>{{ Format::rupiah((int) $tx['amount']) }}</td>
                                    </tr>
                                @endforeach
                            </x-data-table>
                        </section>
                    @endif
                </div>

                <div class="payment-report-footer">
                    <div class="payment-print-total">
                        <div><span>Total Jasa</span><strong>{{ Format::rupiah((int) $paymentSummary['serviceCost']) }}</strong></div>
                        <div><span>Terbayar</span><strong>{{ Format::rupiah((int) $paymentSummary['paid']) }}</strong></div>
                        <div class="is-balance">
                            <span>Sisa Tagihan</span><strong>{{ Format::rupiah((int) $paymentSummary['remaining']) }}</strong>
                        </div>
                    </div>

                    @if ($isPaid)
                        <div class="payment-paid-stamp-row">
                            <div class="paid-service-stamp" aria-label="Stempel lunas {{ $businessData['name'] }}">
                                <img alt="" aria-hidden="true" src="{{ asset('images/brand-mark.svg') }}">
                                <span>
                                    <small>{{ $businessData['name'] }}</small>
                                    <strong>LUNAS</strong>
                                    <small>{{ $businessData['phone'] }}</small>
                                </span>
                            </div>
                        </div>
                    @endif

                    <div class="receipt-footer payment-summary-footer">
                        <div class="receipt-signature"><span>Admin Service</span><strong>Admin Service</strong></div>
                        <div class="receipt-signature"><span>Pelanggan</span><strong>{{ $tracking['customerName'] }}</strong></div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</dialog>
