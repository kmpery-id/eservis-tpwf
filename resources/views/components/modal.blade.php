@props([
    'name' => null,
    'title' => null,
    'eyebrow' => null,
    'brandHead' => false,
    'size' => null,
    'closeable' => true,
    'closeHref' => null,
    'label' => null,
    'open' => false,
])

@php
    $modalClasses = trim('intake-modal' . ($brandHead ? ' intake-modal--brand-head' : '') . ($size ? " {$size}" : ''));
@endphp

<dialog
    x-data="modalLayer({ name: @js($name), closeable: @js((bool) $closeable), initialOpen: @js((bool) $open) })"
    x-modelable="open"
    x-ref="dialog"
    aria-label="{{ $label ?? $title ?? 'Dialog' }}"
    tabindex="-1"
    @if ($open) open @endif
    @open-modal.window="if ($event.detail === name) show()"
    @close-modal.window="if (! $event.detail || $event.detail === name) hide()"
    @keydown.escape.prevent.stop="if (closeable) hide()"
    {{ $attributes->merge(['class' => 'modal-layer']) }}
>
    <div class="intake-modal-backdrop" @mousedown.self="if (closeable) hide()">
        <section aria-modal="true" class="{{ $modalClasses }}" role="dialog">
            @if (isset($header) || $title)
                <header class="intake-modal-header">
                    @isset($header)
                        {{ $header }}
                    @else
                        <div>
                            @if ($eyebrow)
                                <p class="eyebrow">{{ $eyebrow }}</p>
                            @endif
                            <h2>{{ $title }}</h2>
                        </div>
                    @endisset

                    @if ($closeable)
                        @if ($closeHref)
                            <a
                                aria-label="Tutup dialog"
                                class="intake-modal-close"
                                href="{{ $closeHref }}"
                                @click.prevent="hide()"
                            >
                                <x-icon name="X" :size="18" />
                            </a>
                        @else
                            <button
                                aria-label="Tutup dialog"
                                class="intake-modal-close"
                                type="button"
                                @click="hide()"
                            >
                                <x-icon name="X" :size="18" />
                            </button>
                        @endif
                    @endif
                </header>
            @endif

            <div class="intake-modal-scroll intake-modal-body">
                {{ $slot }}
            </div>

            @isset($footer)
                <footer class="intake-modal-footer">
                    {{ $footer }}
                </footer>
            @endisset
        </section>
    </div>
</dialog>
