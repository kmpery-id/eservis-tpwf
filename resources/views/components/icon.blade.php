@props([
    'name',
    'filled' => false,
    'size' => 24,
    'strokeWidth' => null,
])

@php
    $icon = \App\Support\Icons::get($name);
    $slug = \App\Support\Icons::slug($name);
    $isFilled = (bool) $filled;
    $extra = max(0.0, ((float) ($strokeWidth ?? 2) - 1.75) * 0.35);
    $paths = $isFilled ? $icon['filled'] : $icon['regular'];
@endphp

<svg
    {{ $attributes->merge([
        'aria-hidden' => 'true',
        'class' => "fl-icon fl-icon--{$slug}",
        'fill' => 'currentColor',
        'height' => $size,
        'viewBox' => '0 0 24 24',
        'width' => $size,
    ]) }}
    @if ($isFilled) data-filled="true" @endif
>
    @foreach ($paths as $d)
        <path
            d="{{ $d }}"
            @if ($extra > 0)
                stroke="currentColor"
                stroke-linejoin="round"
                stroke-width="{{ $extra }}"
            @endif
        />
    @endforeach
</svg>
