@if ($paginator->hasPages())
    <nav role="navigation" aria-label="Pagination" class="ph-pager-nav">
        @if ($paginator->onFirstPage())
            <span class="ph-page ph-page-disabled" aria-disabled="true">‹</span>
        @else
            <a class="ph-page" href="{{ $paginator->previousPageUrl() }}" rel="prev" aria-label="Previous">‹</a>
        @endif

        @foreach ($elements as $element)
            @if (is_string($element))
                <span class="ph-page ph-page-disabled">{{ $element }}</span>
            @endif
            @if (is_array($element))
                @foreach ($element as $page => $url)
                    @if ($page == $paginator->currentPage())
                        <span class="ph-page ph-page-current" aria-current="page">{{ $page }}</span>
                    @else
                        <a class="ph-page" href="{{ $url }}">{{ $page }}</a>
                    @endif
                @endforeach
            @endif
        @endforeach

        @if ($paginator->hasMorePages())
            <a class="ph-page" href="{{ $paginator->nextPageUrl() }}" rel="next" aria-label="Next">›</a>
        @else
            <span class="ph-page ph-page-disabled" aria-disabled="true">›</span>
        @endif
    </nav>
@endif
