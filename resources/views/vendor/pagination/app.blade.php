@php
    $total = $paginator->total();
    $currentPage = $paginator->currentPage();
    $lastPage = max(1, $paginator->lastPage());
    $start = $total === 0 ? 0 : ($paginator->firstItem() ?? 0);
    $end = $total === 0 ? 0 : ($paginator->lastItem() ?? 0);

    $pages = collect([1, $lastPage, $currentPage, $currentPage - 1, $currentPage + 1])
        ->filter(fn (int $value): bool => $value >= 1 && $value <= $lastPage)
        ->unique()
        ->sort()
        ->values();

    $last = 0;
@endphp

<div class="pagination-bar" role="navigation" aria-label="Navigasi halaman">
    <span>Menampilkan {{ $start }}-{{ $end }} dari {{ $total }} data</span>
    <div class="pagination-controls">
        @if ($paginator->onFirstPage())
            <button type="button" disabled>&lsaquo; Prev</button>
        @else
            <a href="{{ $paginator->previousPageUrl() }}" rel="prev">&lsaquo; Prev</a>
        @endif

        @foreach ($pages as $page)
            @php
                $gap = $page - $last > 1;
                $last = $page;
            @endphp
            <span class="pagination-page-group">
                @if ($gap)
                    <span class="pagination-ellipsis">...</span>
                @endif

                @if ($page === $currentPage)
                    <button type="button" class="active" aria-current="page">{{ $page }}</button>
                @else
                    <a href="{{ $paginator->url($page) }}">{{ $page }}</a>
                @endif
            </span>
        @endforeach

        @if (! $paginator->hasMorePages())
            <button type="button" disabled>Next &rsaquo;</button>
        @else
            <a href="{{ $paginator->nextPageUrl() }}" rel="next">Next &rsaquo;</a>
        @endif
    </div>
</div>
