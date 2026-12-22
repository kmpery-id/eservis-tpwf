@props([
    'status',
    'label' => null,
])

@php
    $value = $status instanceof \BackedEnum ? (string) $status->value : (string) $status;
    $statusClass = 'status-' . strtolower($value);
    $displayText = ($label !== null && $label !== '') ? $label : \App\Support\StatusLabel::text($value);
@endphp

<span {{ $attributes->merge(['class' => "status-badge {$statusClass}"]) }}>{{ $displayText }}</span>
