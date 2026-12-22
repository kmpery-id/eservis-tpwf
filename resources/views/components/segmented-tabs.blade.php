@props([
    'tabs' => [],
    'active' => null,
    'ariaLabel' => 'Tab',
    'idPrefix' => 'tab',
    'panelId' => 'tab-panel',
    'size' => 'md',
])

@php
    $ids = array_values(array_map(fn (array $item) => (string) $item['id'], $tabs));
    $initialActive = $active ?? ($ids[0] ?? '');
@endphp

<div
    x-data="segmentedTabs({ active: @js($initialActive), ids: @js($ids) })"
    x-modelable="active"
    x-ref="list"
    @keydown="onKeyDown($event)"
    aria-label="{{ $ariaLabel }}"
    role="tablist"
    {{ $attributes->merge(['class' => $size === 'sm' ? 'report-segmented is-small' : 'report-segmented']) }}
>
    <span
        aria-hidden="true"
        class="report-segmented-indicator"
        :class="{ 'is-ready': ready }"
        :style="indicatorStyle"
    >
        <span class="report-segmented-blob" :class="{ 'is-moving': ready }"></span>
    </span>

    @foreach ($tabs as $item)
        @php
            $tabId = (string) $item['id'];
        @endphp
        <button
            aria-controls="{{ $panelId }}"
            :aria-selected="(active === @js($tabId)).toString()"
            :class="{ active: active === @js($tabId) }"
            data-tab-id="{{ $tabId }}"
            id="{{ $idPrefix }}-{{ $tabId }}"
            @click="select(@js($tabId))"
            role="tab"
            :tabindex="active === @js($tabId) ? 0 : -1"
            type="button"
        >
            {{ $item['label'] }}
            @if (array_key_exists('count', $item) && $item['count'] !== null)
                <span class="report-segmented-count">{{ $item['count'] }}</span>
            @endif
        </button>
    @endforeach
</div>
