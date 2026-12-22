@props([
    'rating' => 0,
    'size' => null,
    'interactive' => false,
    'name' => 'rating',
    'disabled' => false,
])

@php
    $value = max(0, min(5, (int) $rating));
    $iconSize = $size ?? ($interactive ? 28 : 15);
    $labels = [
        1 => 'Sangat kurang',
        2 => 'Kurang',
        3 => 'Cukup',
        4 => 'Baik',
        5 => 'Sangat baik',
    ];
@endphp

@if ($interactive)
    <div
        x-data="starRatingInput({{ $value }})"
        x-modelable="value"
        {{ $attributes->merge(['class' => 'star-rating-input']) }}
    >
        <input type="hidden" name="{{ $name }}" :value="value">
        <div
            class="star-rating"
            role="radiogroup"
            aria-label="Pilih rating"
            @mouseleave="hovered = 0"
        >
            @for ($i = 1; $i <= 5; $i++)
                <button
                    :aria-checked="(value === {{ $i }}).toString()"
                    aria-label="{{ $i }} bintang - {{ $labels[$i] }}"
                    class="star-rating-button"
                    @disabled($disabled)
                    role="radio"
                    type="button"
                    @click="pick({{ $i }})"
                    @mouseenter="hovered = {{ $i }}"
                >
                    <x-icon
                        name="Star"
                        :size="$iconSize"
                        :filled="true"
                        class="star-icon is-filled"
                        x-show="shown >= {{ $i }}"
                        x-cloak
                    />
                    <x-icon
                        name="Star"
                        :size="$iconSize"
                        :filled="false"
                        class="star-icon"
                        x-show="shown < {{ $i }}"
                    />
                </button>
            @endfor
        </div>
        <span class="star-rating-caption" x-text="caption">
            {{ $value > 0 ? $labels[$value] : 'Ketuk bintang untuk menilai' }}
        </span>
    </div>
@else
    <span
        {{ $attributes->merge([
            'class' => 'star-rating',
            'role' => 'img',
            'aria-label' => "{$value} dari 5 bintang",
        ]) }}
    >
        @for ($i = 1; $i <= 5; $i++)
            <x-icon
                name="Star"
                :size="$iconSize"
                :filled="$i <= $value"
                :class="$i <= $value ? 'star-icon is-filled' : 'star-icon'"
            />
        @endfor
    </span>
@endif
