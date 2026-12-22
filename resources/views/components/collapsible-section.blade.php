@props([
    'id' => null,
    'title',
    'meta' => null,
    'open' => false,
])

<details
    {{ $attributes->merge(['class' => 'collapse-panel', 'id' => $id]) }}
    @if ($open) open @endif
>
    <summary>
        <span>{{ $title }}</span>
        @if ($meta !== null && $meta !== '')
            <small>{{ $meta }}</small>
        @endif
    </summary>
    <div class="collapse-content">
        {{ $slot }}
    </div>
</details>
