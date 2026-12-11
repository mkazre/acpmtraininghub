<x-layout.app :seo="$post" active="programmes">
    <x-slot:head>
        <meta property="article:published_time" content="{{ $post->published_at?->toIso8601String() }}">
        <script type="application/ld+json">{!! json_encode(['@context' => 'https://schema.org', '@type' => 'Article', 'headline' => $post->title, 'datePublished' => $post->published_at?->toIso8601String(), 'author' => ['@type' => 'Person', 'name' => $post->author?->name ?? 'ACPM'], 'publisher' => ['@type' => 'Organization', 'name' => 'ACPM Training Hub'], 'image' => $post->seoImage()], JSON_UNESCAPED_SLASHES) !!}</script>
    </x-slot:head>
    <article>
        <header class="bg-acpm-surface border-b border-acpm-line">
            <div class="container-site pt-14 pb-12 max-w-[920px] flex flex-col gap-5">
                <x-breadcrumb :items="array_filter([['Insights', route('insights.index')], $post->categories->first() ? [$post->categories->first()->name, route('insights.category', $post->categories->first())] : null, [$post->title, null]])" />
                @if($c = $post->categories->first())<a href="{{ route('insights.category', $c) }}" class="self-start chip chip-gold no-underline">{{ $c->name }}</a>@endif
                <h1 class="m-0 font-heading font-semibold text-[clamp(32px,4.4vw,50px)] leading-[1.1] tracking-[-.8px]">{{ $post->title }}</h1>
                @if($post->excerpt)<p class="m-0 text-[20px] text-acpm-muted leading-relaxed">{{ $post->excerpt }}</p>@endif
                <div class="flex flex-wrap items-center gap-4 text-[14px] text-acpm-muted pt-1">
                    @if($post->author)<span class="flex items-center gap-2"><span class="w-8 h-8 rounded-full bg-acpm-navy text-white text-[12px] font-semibold flex items-center justify-center">{{ $post->author->initials }}</span><strong class="text-acpm-ink">{{ $post->author->name }}</strong></span>@endif
                    <span>{{ $post->published_at?->format('j F Y') }}</span><span aria-hidden="true">·</span><span>{{ $post->reading_time }} min read</span>
                </div>
            </div>
        </header>
        @if($post->featured_image)
            <div class="container-site max-w-[1100px] -mb-4 pt-10"><img src="{{ media_url($post->featured_image) }}" alt="" class="w-full aspect-[16/8] object-cover"></div>
        @endif
        <div class="container-site max-w-[920px] py-14 flex flex-col gap-10">
            <div class="prose-acpm !max-w-none">{!! $post->body !!}</div>
            <div class="flex flex-wrap items-center justify-between gap-4 pt-8 border-t border-acpm-line">
                <div class="flex flex-wrap gap-2">@foreach($post->tags as $t)<span class="chip chip-muted">#{{ $t->name }}</span>@endforeach</div>
                <div class="flex items-center gap-2 text-[14px]"><span class="text-acpm-muted">Share</span>
                    <a class="w-9 h-9 border border-acpm-line flex items-center justify-center text-acpm-muted hover:text-acpm-navy" target="_blank" rel="noopener" href="https://www.linkedin.com/sharing/share-offsite/?url={{ urlencode(url()->current()) }}" aria-label="Share on LinkedIn"><x-social-icon network="linkedin" /></a>
                    <a class="w-9 h-9 border border-acpm-line flex items-center justify-center text-acpm-muted hover:text-acpm-navy" target="_blank" rel="noopener" href="https://x.com/intent/post?url={{ urlencode(url()->current()) }}&text={{ urlencode($post->title) }}" aria-label="Share on X"><x-social-icon network="x" /></a>
                </div>
            </div>
        </div>
    </article>
    @if($related->isNotEmpty())
        <section class="bg-acpm-surface border-t border-acpm-line"><div class="container-site py-20 flex flex-col gap-8">
            <h2 class="h-section !text-[32px]">Related insights</h2>
            <div class="grid gap-6" style="grid-template-columns: repeat(auto-fill, minmax(300px, 1fr))">@foreach($related as $r)<x-post-card :post="$r" />@endforeach</div>
        </div></section>
    @endif
</x-layout.app>
