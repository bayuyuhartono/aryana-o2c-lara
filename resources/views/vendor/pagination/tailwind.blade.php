@if ($paginator->hasPages())
    <nav role="navigation" aria-label="{{ __('Pagination Navigation') }}" class="flex flex-wrap items-center justify-between gap-4">
        <p class="text-sm text-muted">
            {{ __('Showing') }} {{ $paginator->firstItem() }} {{ __('to') }} {{ $paginator->lastItem() }} {{ __('of') }} {{ $paginator->total() }} {{ __('results') }}
        </p>

        <div class="join">
            @if ($paginator->onFirstPage())
                <span class="join-item btn btn-sm btn-disabled" aria-disabled="true" aria-label="{{ __('Previous') }}">&laquo;</span>
            @else
                <a href="{{ $paginator->previousPageUrl() }}" rel="prev" class="join-item btn btn-sm" aria-label="{{ __('Previous') }}">&laquo;</a>
            @endif

            @foreach ($elements as $element)
                @if (is_string($element))
                    <span class="join-item btn btn-sm btn-disabled" aria-disabled="true">{{ $element }}</span>
                @endif

                @if (is_array($element))
                    @foreach ($element as $page => $url)
                        @if ($page == $paginator->currentPage())
                            <span class="join-item btn btn-sm btn-active" aria-current="page">{{ $page }}</span>
                        @else
                            <a href="{{ $url }}" class="join-item btn btn-sm" aria-label="{{ __('Go to page :page', ['page' => $page]) }}">{{ $page }}</a>
                        @endif
                    @endforeach
                @endif
            @endforeach

            @if ($paginator->hasMorePages())
                <a href="{{ $paginator->nextPageUrl() }}" rel="next" class="join-item btn btn-sm" aria-label="{{ __('Next') }}">&raquo;</a>
            @else
                <span class="join-item btn btn-sm btn-disabled" aria-disabled="true" aria-label="{{ __('Next') }}">&raquo;</span>
            @endif
        </div>
    </nav>
@endif
