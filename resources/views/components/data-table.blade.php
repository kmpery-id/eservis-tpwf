@props([
    'columns' => [],
    'loading' => false,
    'empty' => false,
    'emptyText' => 'Belum ada data.',
    'skeletonRows' => 5,
    'colCount' => null,
    'filterSkeleton' => false,
])

@php
    $columnCount = max(1, (int) ($colCount ?? count($columns)));
    $bodyContent = isset($rows) ? $rows : $slot;
    $isEmpty = $empty || trim((string) $bodyContent) === '';
@endphp

<div {{ $attributes->merge(['class' => 'table-wrap']) }}>
    @if ($filterSkeleton)
        <table x-data="filterableTable()" :aria-busy="tableLoading ? 'true' : null">
            <thead>
                @isset($header)
                    {{ $header }}
                @else
                    <tr>
                        @foreach ($columns as $column)
                            <th>{{ $column }}</th>
                        @endforeach
                    </tr>
                @endisset
            </thead>
            <tbody x-show="!tableLoading">
                @if ($loading)
                    <x-skeleton variant="table-rows" :columns="$columnCount" :rows="$skeletonRows" />
                @elseif ($isEmpty)
                    <tr>
                        <td colspan="{{ $columnCount }}" class="empty-cell">{{ $emptyText }}</td>
                    </tr>
                @else
                    {{ $bodyContent }}
                @endif
            </tbody>
            <tbody x-cloak x-show="tableLoading" aria-hidden="true">
                <x-skeleton variant="table-rows" :columns="$columnCount" :rows="$skeletonRows" />
            </tbody>
        </table>
    @else
        <table @if ($loading) aria-busy="true" @endif>
            <thead>
                @isset($header)
                    {{ $header }}
                @else
                    <tr>
                        @foreach ($columns as $column)
                            <th>{{ $column }}</th>
                        @endforeach
                    </tr>
                @endisset
            </thead>
            <tbody>
                @if ($loading)
                    <x-skeleton variant="table-rows" :columns="$columnCount" :rows="$skeletonRows" />
                @elseif ($isEmpty)
                    <tr>
                        <td colspan="{{ $columnCount }}" class="empty-cell">{{ $emptyText }}</td>
                    </tr>
                @else
                    {{ $bodyContent }}
                @endif
            </tbody>
        </table>
    @endif
</div>
