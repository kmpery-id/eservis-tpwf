@props([
    'id' => null,
    'name' => null,
    'title' => null,
    'eyebrow' => null,
    'tone' => 'light',
    'brandHead' => false,
    'maxWidth' => 560,
    'panelClass' => '',
    'bodyClass' => '',
    'modalSize' => null,
    'pillIcon' => null,
    'pillLabel' => null,
    'pillClass' => 'secondary-button icon-button',
    'closeLabel' => 'Tutup panel',
    'open' => false,
])

@php
    $modalClasses = trim(
        'intake-modal'
        . ($brandHead ? ' intake-modal--brand-head' : '')
        . ($modalSize ? " {$modalSize}" : '')
    );
    $bubblePanelClasses = trim('anchor-bubble-panel' . ($panelClass !== '' ? " {$panelClass}" : ''));
    $bubbleBodyClasses = trim('anchor-bubble-body' . ($bodyClass !== '' ? " {$bodyClass}" : ''));
@endphp

<div
    @if ($id) id="{{ $id }}" @endif
    class="anchor-bubble-host"
    data-nojs-open="{{ $open ? 'true' : 'false' }}"
    x-data="anchorBubble({
        name: @js($name),
        maxWidth: @js((int) $maxWidth),
        initialOpen: @js((bool) $open),
    })"
    :class="{
        'is-enhanced': abEnhanced,
        'is-bubble-mode': abEnhanced && abMode === 'bubble',
        'is-modal-mode': !abEnhanced || abMode === 'modal',
        'is-open': abVisible,
    }"
    @open-modal.window="if ($event.detail === abName) abShow()"
    @close-modal.window="if (! $event.detail || $event.detail === abName) abClose()"
    @open-anchor-bubble.window="if ($event.detail === abName || $event.detail?.name === abName) abShow()"
    @close-anchor-bubble.window="if (! $event.detail || $event.detail === abName || $event.detail?.name === abName) abClose()"
>
    <div
        x-ref="abBackdrop"
        class="anchor-bubble-backdrop"
        :class="{ 'intake-modal-backdrop': !abEnhanced || abMode === 'modal' }"
        @mousedown.self="if (abMode === 'modal') abClose()"
        @if (! $open) x-cloak @endif
        x-show="abVisible"
    >
        <section
            x-ref="abPanel"
            tabindex="-1"
            role="dialog"
            aria-label="{{ $title ?? 'Dialog' }}"
            :aria-modal="abMode === 'modal' ? 'true' : 'false'"
            :data-closing="abClosing ? 'true' : null"
            :style="abPanelStyle"
            class="anchor-bubble-surface"
            :class="abEnhanced && abMode === 'bubble' ? @js($bubblePanelClasses) : @js($modalClasses)"
        >
            <div
                x-cloak
                x-show="abEnhanced && abMode === 'bubble'"
                data-morph-static=""
                class="anchor-bubble-head is-{{ $tone }}"
                :class="abPillOnLeft ? 'pill-left' : 'pill-right'"
                :style="abHeadStyle"
            >
                <span class="anchor-bubble-title">
                    @if ($eyebrow)
                        <span class="anchor-bubble-eyebrow">{{ $eyebrow }}</span>
                    @endif
                    <span>{{ $title }}</span>
                </span>
                <button
                    aria-label="{{ $closeLabel }}"
                    class="{{ $pillClass }} anchor-bubble-head-pill"
                    type="button"
                    :style="abPillStyle"
                    @click="abClose()"
                >
                    @if ($pillIcon)
                        <x-icon :name="$pillIcon" :size="16" />
                    @endif
                    {{ $pillLabel ?? $title }}
                </button>
            </div>

            <header
                class="intake-modal-header"
                x-show="!abEnhanced || abMode === 'modal'"
            >
                <div>
                    @if ($eyebrow)
                        <p class="eyebrow">{{ $eyebrow }}</p>
                    @endif
                    <h2>{{ $title }}</h2>
                </div>
                <button
                    aria-label="{{ $closeLabel }}"
                    class="intake-modal-close"
                    type="button"
                    @click="abClose()"
                >
                    <x-icon name="X" :size="18" />
                </button>
            </header>

            <div
                class="anchor-bubble-content"
                :class="abEnhanced && abMode === 'bubble' ? @js($bubbleBodyClasses) : 'intake-modal-scroll intake-modal-body'"
            >
                {{ $slot }}
            </div>
        </section>
    </div>
</div>
