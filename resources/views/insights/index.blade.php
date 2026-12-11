<x-layout.app :title="$term ? $term->name.' – Research, insights & publications' : 'Research, insights & publications'" active="programmes">
    <section class="bg-acpm-surface border-b border-acpm-line">
        <div class="container-site pt-14 pb-12 flex flex-col gap-4">
            <x-breadcrumb :items="$term ? [['Insights', route('insights.index')], [$term->name, null]] : [['Insights', null]]" />
            <h1 class="h-page">{{ $term?->name ?? 'Research, insights & publications' }}</h1>
            <p class="m-0 max-w-[640px] text-acpm-muted text-[18px]">{{ $term?->description ?: 'Thought leadership, industry research and practical guidance for construction project managers and built-environment professionals.' }}</p>
            <div class="flex flex-wrap gap-2 pt-3">
                <a href="{{ route('insights.index') }}" class="px-4 py-2 text-[14px] font-semibold no-underline {{ ! $term ? 'bg-acpm-navy text-white' : 'bg-white border border-acpm-line-strong text-acpm-ink hover:border-acpm-ink' }}">All</a>
                @foreach($categories as $c)
                    <a href="{{ route('insights.category', $c) }}" class="px-4 py-2 text-[14px] font-semibold no-underline {{ $term?->id === $c->id ? 'bg-acpm-navy text-white' : 'bg-white border border-acpm-line-strong text-acpm-ink hover:border-acpm-ink' }}">{{ $c->name }} <span class="opacity-60">{{ $c->posts_count }}</span></a>
                @endforeach
            </div>
        </div>
    </section>
    <section class="container-site pt-12 pb-24 flex flex-col gap-10">
        @if($featured)
            <a href="{{ route('insights.show', $featured) }}" class="group grid lg:grid-cols-2 card card-hover overflow-hidden no-underline text-acpm-ink hover:text-acpm-ink">
                <div class="aspect-[16/10] lg:aspect-auto bg-acpm-navy overflow-hidden relative min-h-[280px]">
                    @if($featured->featured_image)<img src="{{ media_url($featured->featured_image) }}" alt="" class="absolute inset-0 w-full h-full object-cover transition-transform duration-500 group-hover:scale-[1.03]">@else<div class="absolute inset-0" style="background-image: radial-gradient(circle at 75% 35%, rgba(162,144,97,.5) 0 110px, transparent 111px), radial-gradient(circle at 10% 110%, rgba(255,255,255,.08) 0 180px, transparent 181px)"></div>@endif
                </div>
                <div class="p-8 lg:p-12 flex flex-col gap-4 justify-center">
                    <p class="eyebrow">Featured · {{ $featured->categories->first()?->name ?? 'Insight' }}</p>
                    <p class="m-0 font-heading text-[clamp(26px,3vw,36px)] font-semibold leading-[1.15]">{{ $featured->title }}</p>
                    @if($featured->excerpt)<p class="m-0 text-acpm-muted text-[17px]">{{ $featured->excerpt }}</p>@endif
                    <p class="m-0 text-[14px] text-acpm-muted">{{ $featured->published_at?->format('j F Y') }} · {{ $featured->reading_time }} min read</p>
                    <span class="link-strong">Read article →</span>
                </div>
            </a>
        @endif
        <div class="grid gap-6" style="grid-template-columns: repeat(auto-fill, minmax(300px, 1fr))">
            @forelse($posts as $post)
                @continue($featured && $post->id === $featured->id)
                <x-post-card :post="$post" />
            @empty
                <p class="text-acpm-muted">No articles published yet.</p>
            @endforelse
        </div>
        {{ $posts->links('components.pagination') }}
    </section>
</x-layout.app>
