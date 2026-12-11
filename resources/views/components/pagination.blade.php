@if ($paginator->hasPages())
<nav aria-label="Pagination" class="flex justify-center flex-wrap gap-2 pt-6">
    @if (! $paginator->onFirstPage())
        <a href="{{ $paginator->previousPageUrl() }}" aria-label="Previous page" class="w-11 h-11 border border-acpm-line-strong text-acpm-ink flex items-center justify-center font-semibold no-underline hover:border-acpm-ink">←</a>
    @endif
    @foreach ($elements as $element)
        @if (is_string($element))
            <span class="w-11 h-11 flex items-center justify-center text-acpm-muted">…</span>
        @endif
        @if (is_array($element))
            @foreach ($element as $page => $url)
                @if ($page == $paginator->currentPage())
                    <span aria-current="page" class="w-11 h-11 bg-acpm-navy text-white flex items-center justify-center font-semibold">{{ $page }}</span>
                @else
                    <a href="{{ $url }}" class="w-11 h-11 border border-acpm-line-strong text-acpm-ink flex items-center justify-center font-semibold no-underline hover:border-acpm-ink">{{ $page }}</a>
                @endif
            @endforeach
        @endif
    @endforeach
    @if ($paginator->hasMorePages())
        <a href="{{ $paginator->nextPageUrl() }}" aria-label="Next page" class="w-11 h-11 border border-acpm-line-strong text-acpm-ink flex items-center justify-center font-semibold no-underline hover:border-acpm-ink">→</a>
    @endif
</nav>
@endif
