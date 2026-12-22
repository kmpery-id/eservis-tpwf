@props([
    'items' => [],
])

<nav {{ $attributes->merge(['class' => 'breadcrumbs', 'aria-label' => 'Breadcrumb']) }}>
    @foreach ($items as $index => $item)
        @php
            $isCurrent = $index === count($items) - 1;
            $href = $item['href'] ?? $item['to'] ?? null;
        @endphp
        <span class="breadcrumb-item">
            @if ($href && ! $isCurrent)
                <a href="{{ $href }}">{{ $item['label'] }}</a>
            @else
                <span>{{ $item['label'] }}</span>
            @endif
        </span>
    @endforeach
</nav>
