{{-- Design-system pagination (set as the default view in AppServiceProvider). --}}
@if ($paginator->hasPages())
    <nav role="navigation" aria-label="Pagination" class="flex items-center justify-between gap-3">
        <p class="text-sm text-ink-muted">
            Showing <span class="font-medium text-ink">{{ $paginator->firstItem() }}</span>–<span class="font-medium text-ink">{{ $paginator->lastItem() }}</span>
            of <span class="font-medium text-ink">{{ $paginator->total() }}</span>
        </p>

        <div class="flex items-center gap-1">
            @if ($paginator->onFirstPage())
                <x-button variant="secondary" square icon="chevron-left" disabled><span class="sr-only">Previous page</span></x-button>
            @else
                <x-button variant="secondary" square icon="chevron-left" :href="$paginator->previousPageUrl()" rel="prev"><span class="sr-only">Previous page</span></x-button>
            @endif

            <div class="hidden items-center gap-1 sm:flex">
                @foreach ($elements as $element)
                    @if (is_string($element))
                        <span class="px-2 text-sm text-ink-subtle" aria-hidden="true">{{ $element }}</span>
                    @endif
                    @if (is_array($element))
                        @foreach ($element as $page => $url)
                            @if ($page == $paginator->currentPage())
                                <span aria-current="page" class="grid h-10 min-w-10 place-items-center pointer-coarse:h-11 pointer-coarse:min-w-11 rounded-control bg-accent-soft px-3 text-sm font-medium text-ink">{{ $page }}</span>
                            @else
                                <a href="{{ $url }}" class="grid h-10 min-w-10 place-items-center pointer-coarse:h-11 pointer-coarse:min-w-11 rounded-control px-3 text-sm text-ink-muted transition-colors duration-150 hover:bg-surface-muted hover:text-ink" aria-label="Page {{ $page }}">{{ $page }}</a>
                            @endif
                        @endforeach
                    @endif
                @endforeach
            </div>

            @if ($paginator->hasMorePages())
                <x-button variant="secondary" square icon="chevron-right" :href="$paginator->nextPageUrl()" rel="next"><span class="sr-only">Next page</span></x-button>
            @else
                <x-button variant="secondary" square icon="chevron-right" disabled><span class="sr-only">Next page</span></x-button>
            @endif
        </div>
    </nav>
@endif
