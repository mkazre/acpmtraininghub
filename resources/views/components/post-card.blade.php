@props(['post'])
<a href="{{ route('insights.show', $post) }}" class="group card card-hover flex flex-col overflow-hidden text-acpm-ink no-underline hover:text-acpm-ink">
    <div class="aspect-[16/9] bg-acpm-surface overflow-hidden relative">
        @if($post->featured_image)
            <img src="{{ media_url($post->featured_image) }}" alt="" loading="lazy" class="w-full h-full object-cover transition-transform duration-500 group-hover:scale-[1.04]">
        @else
            <div class="w-full h-full bg-acpm-navy" style="background-image: radial-gradient(circle at 80% 30%, rgba(162,144,97,.45) 0 70px, transparent 71px), radial-gradient(circle at 20% 120%, rgba(255,255,255,.08) 0 120px, transparent 121px)"></div>
        @endif
    </div>
    <div class="p-6 flex flex-col gap-3 flex-1">
        <p class="eyebrow">{{ $post->categories->first()?->name ?? 'Insight' }} · {{ $post->reading_time }} min read</p>
        <p class="m-0 font-heading font-semibold text-[21px] leading-[1.3]">{{ $post->title }}</p>
        @if($post->excerpt)<p class="m-0 text-[15px] text-acpm-muted line-clamp-3">{{ $post->excerpt }}</p>@endif
        <p class="m-0 mt-auto pt-3 text-[14px] text-acpm-muted">{{ $post->published_at?->format('j F Y') }}</p>
    </div>
</a>
