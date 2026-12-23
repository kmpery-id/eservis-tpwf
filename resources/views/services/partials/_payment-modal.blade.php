@php
    use App\Enums\PaymentMethod;
    use App\Enums\PaymentType;
    use App\Support\BackUrl;
    use App\Support\Format;

    $paymentBaseParams = ['service' => $service];
    if ($backUrl !== BackUrl::DEFAULT_SERVICES_PATH) {
        $paymentBaseParams['back'] = $backUrl;
    }

    $closePaymentUrl = route('services.show', $paymentBaseParams).'#panel-payment';
    $fillFinalUrl = route('services.show', array_merge($paymentBaseParams, ['payment' => 1, 'fill_final' => 1])).'#panel-payment';

    $hasPaymentErrors = $errors->payment->any();
    $allowedModalTypes = [
        PaymentType::PAYMENT->value,
        PaymentType::FINAL_PAYMENT->value,
        PaymentType::REFUND->value,
    ];
    $allowedModalMethods = [
        PaymentMethod::CASH->value,
        PaymentMethod::TRANSFER->value,
        PaymentMethod::QRIS->value,
    ];

    if ($hasPaymentErrors) {
        $initialPaymentType = (string) old('payment_type', PaymentType::PAYMENT->value);
        $initialPaymentMethod = (string) old('payment_method', PaymentMethod::CASH->value);
        $rawOldAmount = old('amount', '');
        $initialAmountInt = is_numeric($rawOldAmount)
            ? max(0, (int) $rawOldAmount)
            : (is_scalar($rawOldAmount) && preg_replace('/\D/', '', (string) $rawOldAmount) !== ''
                ? (int) preg_replace('/\D/', '', (string) $rawOldAmount)
                : 0);
        $initialAmountDisplay = is_scalar($rawOldAmount) && trim((string) $rawOldAmount) !== ''
            ? ($initialAmountInt > 0 && preg_match('/^\d+(\.\d{3})*$/', trim((string) $rawOldAmount)) === 1
                ? number_format($initialAmountInt, 0, ',', '.')
                : (string) $rawOldAmount)
            : '';
        $initialPaymentNote = (string) old('note', '');
    } elseif ($fillFinalPaymentRequested) {
        $initialPaymentType = PaymentType::FINAL_PAYMENT->value;
        $initialPaymentMethod = PaymentMethod::CASH->value;
        $initialAmountInt = $financialSummary->remaining;
        $initialAmountDisplay = $initialAmountInt > 0 ? number_format($initialAmountInt, 0, ',', '.') : '';
        $initialPaymentNote = 'Pelunasan biaya jasa service.';
    } else {
        $initialPaymentType = PaymentType::PAYMENT->value;
        $initialPaymentMethod = PaymentMethod::CASH->value;
        $initialAmountInt = 0;
        $initialAmountDisplay = '';
        $initialPaymentNote = '';
    }

    if (! in_array($initialPaymentType, $allowedModalTypes, true)) {
        $initialPaymentType = PaymentType::PAYMENT->value;
    }
    if (! in_array($initialPaymentMethod, $allowedModalMethods, true)) {
        $initialPaymentMethod = PaymentMethod::CASH->value;
    }

    $paymentTypeOptions = [
        PaymentType::PAYMENT->value => 'Pembayaran',
        PaymentType::FINAL_PAYMENT->value => 'Pelunasan',
        PaymentType::REFUND->value => 'Refund/Koreksi',
    ];
    $paymentMethodOptions = [
        PaymentMethod::CASH->value => 'Tunai',
        PaymentMethod::TRANSFER->value => 'Transfer',
        PaymentMethod::QRIS->value => 'QRIS',
    ];
@endphp

<x-modal
    id="payment-modal"
    name="payment-modal"
    label="Catat Pembayaran"
    size="payment-modal"
    :open="$openPaymentModal"
    :close-href="$closePaymentUrl"
>
    <x-slot:header>
        <div>
            <p class="eyebrow">{{ $service->service_code }}</p>
            <h2 id="payment-modal-title">
                <x-icon name="Banknote" :size="18" />
                Catat Pembayaran
            </h2>
        </div>
    </x-slot:header>

    <div class="payment-modal-content">
        <div class="payment-modal-summary">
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
        </div>

        @if ($hasPaymentErrors)
            <p class="error-text" role="alert">{{ $errors->payment->first() }}</p>
        @endif

        <form
            class="form-grid payment-modal-form"
            method="POST"
            action="{{ route('services.payments.store', $service) }}"
            x-data="paymentForm({
                serviceCode: @js($service->service_code),
                remaining: @js($financialSummary->remaining),
                paymentType: @js($initialPaymentType),
                paymentMethod: @js($initialPaymentMethod),
                amount: @js($initialAmountInt),
                amountDisplay: @js($initialAmountDisplay),
                note: @js($initialPaymentNote),
            })"
            @reset-payment-form.window="reset()"
            @submit="handleSubmit($event)"
        >
            @csrf
            @if ($backUrl !== BackUrl::DEFAULT_SERVICES_PATH)
                <input type="hidden" name="back" value="{{ $backUrl }}">
            @endif

            <label>Jenis Pembayaran
                <x-select
                    aria-label="Jenis pembayaran"
                    name="payment_type"
                    :options="$paymentTypeOptions"
                    :value="$initialPaymentType"
                    x-model="paymentType"
                />
            </label>

            <label>Metode
                <x-select
                    aria-label="Metode pembayaran"
                    name="payment_method"
                    :options="$paymentMethodOptions"
                    :value="$initialPaymentMethod"
                    x-model="paymentMethod"
                />
            </label>

            <label>Nominal
                <div class="money-input">
                    <span>Rp</span>
                    <input
                        data-autofocus
                        aria-label="Nominal pembayaran"
                        inputmode="numeric"
                        placeholder="0"
                        type="text"
                        name="amount"
                        :name="null"
                        value="{{ $initialAmountDisplay }}"
                        x-model="amountDisplay"
                        @focus="$event.currentTarget.select()"
                        @input="onAmountInput($event)"
                    >
                    <input
                        type="hidden"
                        name="amount"
                        disabled
                        :disabled="false"
                        :value="amount"
                    >
                </div>
            </label>

            <label>Catatan
                <input
                    type="text"
                    name="note"
                    placeholder="Catatan optional"
                    value="{{ $initialPaymentNote }}"
                    x-model="note"
                >
            </label>

            <div class="payment-modal-actions">
                <a
                    class="secondary-button"
                    href="{{ $fillFinalUrl }}"
                    @click.prevent="fillFinalPayment()"
                >Isi Sisa Tagihan</a>
                <button
                    class="primary-button"
                    type="submit"
                    :disabled="amount <= 0"
                >Simpan Pembayaran</button>
            </div>
        </form>
    </div>
</x-modal>
