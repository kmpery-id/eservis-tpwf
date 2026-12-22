@props([
    'status',
])

@php
    $value = $status instanceof \BackedEnum ? (string) $status->value : (string) $status;
    $statusClass = 'status-' . strtolower($value);
@endphp

<span {{ $attributes->merge(['class' => "status-badge {$statusClass}"]) }}>{{ \App\Support\StatusLabel::text($value) }}</span>
