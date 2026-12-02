@php
    $current = $paginator->currentPage();
    $last = method_exists($paginator, 'lastPage') ? $paginator->lastPage() : $current;
    $total = method_exists($paginator, 'total') ? $paginator->total() : null;
    $firstItem = $paginator->firstItem();
    $lastItem = $paginator->lastItem();

    $start = 1;
    $end = $last;

    if ($last > 5) {
        $start = max(1, $current - 2);
        $end = min($last, $current + 2);

        if ($current <= 3) {
            $start = 1;
            $end = 5;
        } elseif ($current >= $last - 2) {
            $start = $last - 4;
            $end = $last;
        }
    }

    $pages = $last > 0 ? range($start, $end) : [];
@endphp

@if ($paginator->hasPages() || $total !== null)
    <nav class="pagination-nav" aria-label="Pagination">
        <div class="pagination-info">
            @if ($total !== null)
                Showing {{ $firstItem ?? 0 }} to {{ $lastItem ?? 0 }} of {{ $total }} results
            @else
                Page {{ $current }}
            @endif
        </div>

        @if ($paginator->hasPages())
            <div class="pagination-links">
                @if ($paginator->onFirstPage())
                    <span class="pagination-btn disabled" aria-hidden="true">&laquo;</span>
                @else
                    <a class="pagination-btn" href="{{ $paginator->previousPageUrl() }}" rel="prev" aria-label="Previous page">&laquo;</a>
                @endif

                @if ($start > 1)
                    @if ($start > 2)
                        <span class="pagination-ellipsis" aria-hidden="true">...</span>
                    @endif
                    <a class="pagination-btn" href="{{ $paginator->url(1) }}">1</a>
                @endif

                @foreach ($pages as $page)
                    @if ($page === $current)
                        <span class="pagination-btn active" aria-current="page">{{ $page }}</span>
                    @else
                        <a class="pagination-btn" href="{{ $paginator->url($page) }}">{{ $page }}</a>
                    @endif
                @endforeach

                @if ($end < $last)
                    @if ($end < $last - 1)
                        <span class="pagination-ellipsis" aria-hidden="true">...</span>
                    @endif
                    <a class="pagination-btn" href="{{ $paginator->url($last) }}">{{ $last }}</a>
                @endif

                @if ($paginator->hasMorePages())
                    <a class="pagination-btn" href="{{ $paginator->nextPageUrl() }}" rel="next" aria-label="Next page">&raquo;</a>
                @else
                    <span class="pagination-btn disabled" aria-hidden="true">&raquo;</span>
                @endif
            </div>
        @endif
    </nav>
@endif
