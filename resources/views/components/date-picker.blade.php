@props([
    'name' => null,
    'id' => null,
    'value' => '',
    'placeholder' => 'Pilih tanggal',
    'ariaLabel' => null,
    'min' => null,
    'max' => null,
    'disabled' => false,
    'required' => false,
    'invalid' => false,
    'wrapperClass' => '',
])

@php
    $resolvedAriaLabel = $ariaLabel ?? $attributes->get('aria-label') ?? 'Pilih tanggal';
    $pickerId = $id ?: 'dp-' . substr(md5(($name ?? 'date') . '-' . uniqid('', true)), 0, 8);
    $dateValue = is_scalar($value) ? (string) $value : '';

    $initialDisplay = $placeholder;
    $hasInitialDate = false;
    if (preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $dateValue, $matches) === 1) {
        $monthsId = [
            1 => 'Januari', 2 => 'Februari', 3 => 'Maret', 4 => 'April',
            5 => 'Mei', 6 => 'Juni', 7 => 'Juli', 8 => 'Agustus',
            9 => 'September', 10 => 'Oktober', 11 => 'November', 12 => 'Desember',
        ];
        $y = (int) $matches[1];
        $m = (int) $matches[2];
        $d = (int) $matches[3];
        if (checkdate($m, $d, $y)) {
            $initialDisplay = sprintf('%02d %s %04d', $d, $monthsId[$m], $y);
            $hasInitialDate = true;
        }
    }

    $xModelAttrs = $attributes->whereStartsWith('x-model')->getAttributes();
    $xModelExpr = count($xModelAttrs) > 0 ? (string) array_values($xModelAttrs)[0] : '';

    $extraWrapperClass = trim((string) $attributes->get('class', '') . ' ' . $wrapperClass);
    $nativeAttributes = $attributes->except(['class', 'aria-label']);
@endphp

<div
    class="custom-date-picker{{ $invalid ? ' has-error' : '' }}{{ $extraWrapperClass !== '' ? ' ' . $extraWrapperClass : '' }}"
    x-data="customDatePicker({
        id: @js($pickerId),
        placeholder: @js($placeholder),
        ariaLabel: @js((string) $resolvedAriaLabel),
    })"
    :class="{ 'is-enhanced': dpEnhanced, 'is-open': dpOpen, 'has-error': dpInvalid }"
    @if ($xModelExpr !== '')
        x-effect="void ({{ $xModelExpr }}); $nextTick(() => dpSyncFromNative())"
    @endif
>
    <input
        x-ref="dpNative"
        class="custom-date-native"
        type="date"
        id="{{ $pickerId }}"
        @if ($name !== null) name="{{ $name }}" @endif
        value="{{ $dateValue }}"
        @if ($min !== null && $min !== '') min="{{ $min }}" @endif
        @if ($max !== null && $max !== '') max="{{ $max }}" @endif
        @if ($resolvedAriaLabel) aria-label="{{ $resolvedAriaLabel }}" @endif
        @if ($disabled) disabled @endif
        @if ($required) required @endif
        @if ($invalid) aria-invalid="true" @endif
        :tabindex="dpEnhanced ? -1 : 0"
        :aria-hidden="dpEnhanced ? 'true' : null"
        {{ $nativeAttributes }}
    >

    <button
        x-ref="dpTrigger"
        x-cloak
        x-show="dpEnhanced"
        type="button"
        class="custom-date-trigger{{ $hasInitialDate ? '' : ' is-placeholder' }}"
        :class="{ 'is-placeholder': dpIsPlaceholder }"
        aria-haspopup="dialog"
        aria-expanded="false"
        :aria-expanded="dpOpen ? 'true' : 'false'"
        aria-controls="{{ $pickerId }}-calendar"
        @if ($resolvedAriaLabel) aria-label="{{ $resolvedAriaLabel }}" @endif
        @if ($disabled) disabled @endif
        :disabled="dpDisabled"
        @click="dpToggle()"
        @keydown="dpKeyDown($event)"
    >
        <span x-text="dpDisplayText">{{ $initialDisplay }}</span>
        <x-icon name="CalendarDays" :size="16" />
    </button>
</div>
