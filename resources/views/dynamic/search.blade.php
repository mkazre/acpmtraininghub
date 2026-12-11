<form action="{{ route('search') }}" method="GET" class="flex flex-wrap gap-3">
    <label class="flex-1 min-w-[260px] flex items-center gap-2.5 bg-white border border-acpm-line-strong px-5 h-[52px]">
        <svg aria-hidden="true" width="18" height="18" viewBox="0 0 20 20" fill="none" stroke="#4A5A6E" stroke-width="2"><circle cx="9" cy="9" r="6"/><path d="m14 14 4 4"/></svg>
        <span class="sr-only">Search</span>
        <input type="search" name="q" placeholder="{{ $attrs['placeholder'] ?? 'Search programmes, topics or insights' }}" class="flex-1 border-0 outline-none bg-transparent">
    </label>
    <button class="btn btn-primary">Search</button>
</form>
