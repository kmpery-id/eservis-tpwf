@props([
    'variant' => 'block',
    'width' => '100%',
    'height' => '12px',
    'radius' => null,
    'columns' => 4,
    'rows' => 5,
    'label' => 'Memuat data...',
])

@php
    $widths = ['72%', '58%', '84%', '46%', '64%', '52%', '78%', '40%'];
    $widthCss = is_numeric($width) ? "{$width}px" : $width;
    $heightCss = is_numeric($height) ? "{$height}px" : $height;
    $radiusCss = $radius !== null ? (is_numeric($radius) ? "{$radius}px" : $radius) : null;
@endphp

@if ($variant === 'block')
    <span
        aria-hidden="true"
        {{ $attributes->merge(['class' => 'skeleton-block']) }}
        style="width: {{ $widthCss }}; height: {{ $heightCss }};{{ $radiusCss ? " border-radius: {$radiusCss};" : '' }}"
    ></span>
@elseif ($variant === 'table-rows')
    @for ($r = 0; $r < (int) $rows; $r++)
        <tr class="skeleton-row">
            @for ($c = 0; $c < (int) $columns; $c++)
                <td>
                    <span
                        aria-hidden="true"
                        class="skeleton-block"
                        style="width: {{ $widths[($r + $c) % count($widths)] }}; height: 12px;"
                    ></span>
                </td>
            @endfor
        </tr>
    @endfor
@else
    <div
        aria-busy="true"
        aria-live="polite"
        role="status"
        {{ $attributes->merge(['class' => "page-stack skeleton-page skeleton-{$variant}"]) }}
    >
        <span class="sr-only">{{ $label }}</span>

        @if ($variant !== 'report')
            <div class="skeleton-heading">
                <span aria-hidden="true" class="skeleton-block" style="width: 110px; height: 10px;"></span>
                <span aria-hidden="true" class="skeleton-block" style="width: 240px; height: 20px;"></span>
            </div>
        @endif

        @if ($variant === 'dashboard')
            <div class="skeleton-metrics">
                @for ($i = 0; $i < 4; $i++)
                    <div class="panel skeleton-card">
                        <span aria-hidden="true" class="skeleton-block" style="width: 55%; height: 10px;"></span>
                        <span aria-hidden="true" class="skeleton-block" style="width: 35%; height: 22px;"></span>
                    </div>
                @endfor
            </div>
            <div class="skeleton-columns">
                <div class="panel skeleton-card">
                    <span aria-hidden="true" class="skeleton-block" style="width: 40%; height: 14px;"></span>
                    @for ($i = 0; $i < 5; $i++)
                        <span aria-hidden="true" class="skeleton-block" style="width: {{ $i % 3 === 2 ? '62%' : ($i % 2 ? '88%' : '76%') }}; height: 10px;"></span>
                    @endfor
                </div>
                <div class="panel skeleton-card">
                    <span aria-hidden="true" class="skeleton-block" style="width: 40%; height: 14px;"></span>
                    @for ($i = 0; $i < 4; $i++)
                        <span aria-hidden="true" class="skeleton-block" style="width: {{ $i % 3 === 2 ? '62%' : ($i % 2 ? '88%' : '76%') }}; height: 10px;"></span>
                    @endfor
                </div>
            </div>
        @elseif ($variant === 'detail')
            <div class="skeleton-columns skeleton-columns-detail">
                <div class="skeleton-column">
                    <div class="panel skeleton-card">
                        <span aria-hidden="true" class="skeleton-block" style="width: 40%; height: 14px;"></span>
                        @for ($i = 0; $i < 4; $i++)
                            <span aria-hidden="true" class="skeleton-block" style="width: {{ $i % 3 === 2 ? '62%' : ($i % 2 ? '88%' : '76%') }}; height: 10px;"></span>
                        @endfor
                    </div>
                    <div class="panel skeleton-card">
                        <span aria-hidden="true" class="skeleton-block" style="width: 40%; height: 14px;"></span>
                        @for ($i = 0; $i < 3; $i++)
                            <span aria-hidden="true" class="skeleton-block" style="width: {{ $i % 3 === 2 ? '62%' : ($i % 2 ? '88%' : '76%') }}; height: 10px;"></span>
                        @endfor
                    </div>
                </div>
                <div class="panel skeleton-card">
                    <span aria-hidden="true" class="skeleton-block" style="width: 40%; height: 14px;"></span>
                    @for ($i = 0; $i < 7; $i++)
                        <span aria-hidden="true" class="skeleton-block" style="width: {{ $i % 3 === 2 ? '62%' : ($i % 2 ? '88%' : '76%') }}; height: 10px;"></span>
                    @endfor
                </div>
            </div>
        @elseif ($variant === 'report')
            <div class="panel skeleton-card">
                <span aria-hidden="true" class="skeleton-block" style="width: 40%; height: 14px;"></span>
                @for ($i = 0; $i < 2; $i++)
                    <span aria-hidden="true" class="skeleton-block" style="width: {{ $i % 2 ? '88%' : '76%' }}; height: 10px;"></span>
                @endfor
            </div>
            <div class="panel skeleton-card">
                <span aria-hidden="true" class="skeleton-block" style="width: 40%; height: 14px;"></span>
                @for ($i = 0; $i < 6; $i++)
                    <span aria-hidden="true" class="skeleton-block" style="width: {{ $i % 3 === 2 ? '62%' : ($i % 2 ? '88%' : '76%') }}; height: 10px;"></span>
                @endfor
            </div>
        @endif
    </div>
@endif
