@if ($paginator->hasPages())
    <nav role="navigation" aria-label="{{ __('Pagination Navigation') }}" class="join">
        @if ($paginator->onFirstPage())
            <span class="join-item btn btn-sm btn-disabled" aria-disabled="true">{!! __('pagination.previous') !!}</span>
        @else
            <a href="{{ $paginator->previousPageUrl() }}" rel="prev" class="join-item btn btn-sm">{!! __('pagination.previous') !!}</a>
        @endif

        @if ($paginator->hasMorePages())
            <a href="{{ $paginator->nextPageUrl() }}" rel="next" class="join-item btn btn-sm">{!! __('pagination.next') !!}</a>
        @else
            <span class="join-item btn btn-sm btn-disabled" aria-disabled="true">{!! __('pagination.next') !!}</span>
        @endif
    </nav>
@endif
