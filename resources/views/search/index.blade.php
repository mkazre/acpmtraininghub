<x-layout.app :title="$q ? 'Search: '.$q : 'Search'" noindex>
    <section class="bg-acpm-surface border-b border-acpm-line">
        <div class="container-site pt-14 pb-12 flex flex-col gap-4">
            <x-breadcrumb :items="[['Search', null]]" />
            <h1 class="h-page">{{ $q ? 'Results for “'.$q.'”' : 'Search the Training Hub' }}</h1>
            <form action="{{ route('search') }}" class="flex flex-wrap gap-3 pt-2 max-w-[760px]">
                <label class="flex-1 min-w-[260px] flex items-center gap-2.5 bg-white border border-acpm-line-strong px-5 h-[52px] focus-within:border-acpm-navy">
                    <svg aria-hidden="true" width="18" height="18" viewBox="0 0 20 20" fill="none" stroke="#4A5A6E" stroke-width="2"><circle cx="9" cy="9" r="6"/><path d="m14 14 4 4"/></svg>
                    <span class="sr-only">Search</span>
                    <input type="search" name="q" value="{{ $q }}" placeholder="Search programmes, insights and pages" class="flex-1 border-0 outline-none bg-transparent" autofocus>
                </label>
                <button class="btn btn-primary">Search</button>
            </form>
            @if($q)<p class="m-0 text-acpm-muted text-[15px]">{{ $results->count() }} {{ \Illuminate\Support\Str::plural('result', $results->count()) }}</p>@endif
        </div>
    </section>
    <section class="container-site pt-10 pb-24 max-w-[960px]">
        <div class="flex flex-col">
            @forelse($results as $r)
                <a href="{{ $r['url'] }}" class="group py-6 border-b border-acpm-line flex flex-col gap-1.5 no-underline text-acpm-ink hover:text-acpm-ink">
                    <span class="flex items-center gap-3"><span class="chip chip-muted">{{ $r['type'] }}</span><span class="text-[13px] text-acpm-muted">{{ $r['meta'] }}</span></span>
                    <span class="font-heading text-[22px] font-semibold group-hover:text-acpm-link">{{ $r['title'] }}</span>
                    @if($r['excerpt'])<span class="text-acpm-muted text-[15px]">{{ $r['excerpt'] }}</span>@endif
                </a>
            @empty
                @if($q)<div class="card p-10 text-center"><p class="m-0 font-heading text-[22px] font-semibold">Nothing found</p><p class="text-acpm-muted mt-2 mb-5">Try fewer or different words.</p><a href="{{ route('catalogue') }}" class="btn btn-outline btn-md">Browse all programmes</a></div>@endif
            @endforelse
        </div>
    </section>
</x-layout.app>
