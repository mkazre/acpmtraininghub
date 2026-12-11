<x-layout.app title="Page not found" noindex>
    <section class="bg-acpm-navy text-white relative overflow-hidden">
        <div class="absolute right-[-120px] top-[-80px] w-[420px] h-[420px] rounded-full bg-white/[.04]"></div>
        <div class="absolute right-[18%] bottom-[-60px] w-[180px] h-[180px] rounded-full bg-acpm-gold/25"></div>
        <div class="container-site relative py-24 lg:py-32 flex flex-col gap-6 max-w-[860px]">
            <p class="eyebrow !text-acpm-gold-light">ERROR 404</p>
            <h1 class="h-display">We couldn't find that page.</h1>
            <p class="m-0 text-[18px] text-acpm-on-navy max-w-[560px]">The page may have moved when we upgraded the Training Hub. Try searching, or start from one of these.</p>
            <form action="{{ route('search') }}" class="flex flex-wrap gap-3 pt-2 max-w-[600px]">
                <input type="search" name="q" placeholder="Search programmes and insights" class="field flex-1 min-w-[240px] !h-[54px]" aria-label="Search">
                <button class="btn btn-gold">Search</button>
            </form>
            <div class="flex flex-wrap gap-3 pt-2">
                <a href="{{ route('catalogue') }}" class="btn btn-ghost-light">Browse programmes</a>
                <a href="{{ route('home') }}" class="btn btn-ghost-light">Go home</a>
                @auth<a href="{{ route('my-learning') }}" class="btn btn-ghost-light">My learning</a>@endauth
            </div>
        </div>
    </section>
</x-layout.app>
