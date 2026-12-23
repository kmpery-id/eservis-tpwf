@props([
    'name' => null,
    'id' => null,
    'options' => [],
    'value' => null,
    'placeholder' => null,
    'ariaLabel' => null,
    'disabled' => false,
    'required' => false,
    'invalid' => false,
    'autofocus' => false,
    'wrapperClass' => '',
])

@php
    $resolvedAriaLabel = $ariaLabel ?? $attributes->get('aria-label');
    $selectId = $id ?: 'cs-' . substr(md5(($name ?? 'select') . '-' . uniqid('', true)), 0, 8);
    $selectedValue = $value !== null ? (string) $value : '';
    $hasSlot = trim((string) $slot) !== '';

    $normalizedOptions = [];
    if (is_iterable($options)) {
        foreach ($options as $optKey => $optVal) {
            if (is_array($optVal) && array_key_exists('value', $optVal) && array_key_exists('label', $optVal)) {
                $normalizedOptions[] = [
                    'value' => (string) $optVal['value'],
                    'label' => (string) $optVal['label'],
                    'disabled' => (bool) ($optVal['disabled'] ?? false),
                ];
            } else {
                $normalizedOptions[] = [
                    'value' => (string) $optKey,
                    'label' => (string) $optVal,
                    'disabled' => false,
                ];
            }
        }
    }

    $cleanPlaceholder = static function (string $label): string {
        return (string) preg_replace('/^\s*--\s*(.*?)\s*--\s*$/', '$1', $label);
    };

    $selectedOpt = null;
    foreach ($normalizedOptions as $opt) {
        if ($opt['value'] === $selectedValue) {
            $selectedOpt = $opt;
            break;
        }
    }

    $fallbackPlaceholder = $placeholder ?? 'Pilih opsi';
    $initialDisplayLabel = $selectedOpt !== null
        ? $cleanPlaceholder($selectedOpt['label'])
        : $fallbackPlaceholder;
    $initialShowsPlaceholder = $selectedOpt === null
        || ($selectedOpt['value'] === '' && preg_match('/^\s*--\s*(.*?)\s*--\s*$/', $selectedOpt['label']) === 1);

    $xModelAttrs = $attributes->whereStartsWith('x-model')->getAttributes();
    $xModelExpr = count($xModelAttrs) > 0 ? (string) array_values($xModelAttrs)[0] : '';

    $extraWrapperClass = trim((string) $attributes->get('class', '') . ' ' . $wrapperClass);
    $triggerAutofocus = $autofocus || $attributes->has('data-autofocus');
    $nativeAttributes = $attributes->except(['class', 'aria-label', 'data-autofocus']);
@endphp

<div
    class="custom-select{{ $invalid ? ' has-error' : '' }}{{ $extraWrapperClass !== '' ? ' ' . $extraWrapperClass : '' }}"
    x-data="customSelect({
        id: @js($selectId),
        placeholder: @js($fallbackPlaceholder),
        ariaLabel: @js((string) ($resolvedAriaLabel ?? '')),
    })"
    :class="{ 'is-enhanced': csEnhanced, 'is-open': csOpen, 'has-error': csInvalid }"
    @if ($xModelExpr !== '')
        x-effect="void ({{ $xModelExpr }}); $nextTick(() => csSyncFromNative())"
    @endif
>
    <select
        x-ref="csNative"
        class="custom-select-native"
        id="{{ $selectId }}"
        @if ($name !== null) name="{{ $name }}" @endif
        @if ($resolvedAriaLabel) aria-label="{{ $resolvedAriaLabel }}" @endif
        @if ($disabled) disabled @endif
        @if ($required) required @endif
        @if ($invalid) aria-invalid="true" @endif
        :tabindex="csEnhanced ? -1 : 0"
        :aria-hidden="csEnhanced ? 'true' : null"
        {{ $nativeAttributes }}
    >
        @if ($hasSlot)
            {{ $slot }}
        @else
            @foreach ($normalizedOptions as $opt)
                <option
                    value="{{ $opt['value'] }}"
                    @selected($selectedValue === $opt['value'])
                    @disabled($opt['disabled'])
                >{{ $opt['label'] }}</option>
            @endforeach
        @endif
    </select>

    <button
        x-ref="csTrigger"
        x-cloak
        x-show="csEnhanced"
        type="button"
        class="custom-select-trigger{{ $initialShowsPlaceholder ? ' is-placeholder' : '' }}"
        :class="{ 'is-placeholder': csShowsPlaceholder }"
        aria-haspopup="listbox"
        aria-expanded="false"
        :aria-expanded="csOpen ? 'true' : 'false'"
        aria-controls="{{ $selectId }}-listbox"
        :aria-activedescendant="csActiveDescendant"
        @if ($resolvedAriaLabel) aria-label="{{ $resolvedAriaLabel }}" @endif
        @if ($triggerAutofocus) data-autofocus @endif
        @if ($disabled) disabled @endif
        :disabled="csDisabled"
        @click="csToggle()"
        @keydown="csKeyDown($event)"
    >
        <span x-text="csDisplayLabel">{{ $initialDisplayLabel }}</span>
        <x-icon name="ChevronDown" :size="16" />
    </button>
</div>
