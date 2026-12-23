@php
    use App\Enums\PaymentType;
    use App\Support\ActorLabel;
    use App\Support\BackUrl;
    use App\Support\Format;
    use App\Support\StatusLabel;

    $paymentRouteParams = ['service' => $service];
    if ($backUrl !== BackUrl::DEFAULT_SERVICES_PATH) {
        $paymentRouteParams['back'] = $backUrl;
    }

    $openPaymentUrl = route('services.show', array_merge($paymentRouteParams, ['payment' => 1])).'#panel-payment';
@endphp

<section id="panel-payment" class="panel payment-panel">
    <div class="section-title compact-section-title">
        <div>
            <h3>Pembayaran</h3>
            <p class="muted">Ringkasan transaksi biaya jasa.</p>
        </div>
        <x-status-badge :status="$financialSummary->paymentStatus" />
    </div>

    <div class="payment-summary-strip">
        <div>
            <span>Total Jasa</span>
            <strong>{{ Format::rupiah($financialSummary->serviceCost) }}</strong>
        </div>
        <div>
            <span>Terbayar</span>
            <strong>{{ Format::rupiah($financialSummary->paid) }}</strong>
        </div>
        <div>
            <span>Sisa Tagihan</span>
            <strong>{{ Format::rupiah($financialSummary->remaining) }}</strong>
        </div>
        <div>
            <span>Status</span>
            <strong>{{ StatusLabel::text($financialSummary->paymentStatus) }}</strong>
        </div>
    </div>

    <div class="search-inline payment-actions">
        <a
            class="primary-button icon-button"
            href="{{ route('services.invoice', $service) }}"
            rel="noopener noreferrer"
            target="_blank"
        >
            <x-icon name="Printer" :size="14" />
            Cetak Ringkasan
        </a>
        @if ($canRecordPayment)
            <a
                aria-controls="payment-modal"
                aria-haspopup="dialog"
                class="secondary-button icon-button"
                href="{{ $openPaymentUrl }}"
                @click.prevent="$dispatch('reset-payment-form'); $dispatch('open-modal', 'payment-modal')"
            >
                <x-icon name="Banknote" :size="14" />
                Catat Pembayaran
            </a>
        @endif
    </div>

    <details class="inner-collapse">
        <summary>Riwayat pembayaran ({{ $service->payments->count() }})</summary>
        <x-data-table
            :columns="['Tanggal', 'Jenis', 'Metode', 'Nominal', 'Penerima', 'Catatan']"
            :empty="$service->payments->isEmpty()"
        >
            @foreach ($service->payments as $payment)
                @php
                    $isRefund = $payment->payment_type === PaymentType::REFUND;
                    $typeLabel = $isRefund ? 'Refund/Koreksi' : $payment->payment_type->label();
                    $methodLabel = $payment->payment_method->label();
                    $receiverName = ActorLabel::name($payment->receiver, $service->creator);
                @endphp
                <tr>
                    <td>{{ Format::dateText($payment->paid_at) }}</td>
                    <td>{{ $typeLabel }}</td>
                    <td>{{ $methodLabel }}</td>
                    <td>
                        @if ($isRefund)
                            <span class="payment-amount-refund">{{ Format::rupiah(-$payment->amount) }}</span>
                        @else
                            {{ Format::rupiah($payment->amount) }}
                        @endif
                    </td>
                    <td>{{ $receiverName !== '' ? $receiverName : '-' }}</td>
                    <td>{{ $payment->note ?: '-' }}</td>
                </tr>
            @endforeach
        </x-data-table>
    </details>
</section>
