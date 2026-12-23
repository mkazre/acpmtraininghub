@props(['course', 'index' => 0])
@php
    $tints = ['#012D6B', '#2F5D8A', '#7A4E2D', '#2E6B57', '#5B4B8A', '#8A3B3B'];
    $tint = $course->category?->color ?: $tints[($course->category_id ?? $index) % count($tints)];
    $rating = $course->reviews_avg_rating ?? null;
    $next = $course->relationLoaded('liveSessions') ? $course->liveSessions->first(fn ($s) => $s->starts_at->isFuture()) : null;
@endphp
<a href="{{ route('courses.show', $course) }}" class="group card card-hover flex flex-col overflow-hidden text-acpm-ink no-underline hover:text-acpm-ink">
    <div class="relative h-[150px] p-[18px] flex flex-col justify-between overflow-hidden"
         style="background: {{ $tint }}; background-image: radial-gradient(circle at 85% 20%, rgba(255,255,255,.18) 0 60px, transparent 61px), radial-gradient(circle at 70% 120%, rgba(255,255,255,.10) 0 90px, transparent 91px)">
        @if($course->featured_image)
            <img src="{{ media_url($course->featured_image) }}" alt="" loading="lazy" class="absolute inset-0 w-full h-full object-cover transition-transform duration-500 group-hover:scale-[1.04]">
            <span class="absolute inset-0 bg-gradient-to-t from-black/55 via-black/10 to-transparent"></span>
        @endif
        <span class="relative self-start px-3 py-1.5 bg-white/92 text-acpm-ink text-[12px] font-semibold">{{ $course->category?->name ?? 'Programme' }}</span>
        <span class="relative flex justify-between items-end gap-2">
            <span class="font-heading text-[13px] font-semibold tracking-[1px] text-white uppercase">{{ $course->format_label }}</span>
            @if($next)
                <span class="text-[12px] font-semibold text-white/90">Live {{ $next->starts_at->format('j M') }}</span>
            @endif
        </span>
    </div>
    <div class="@container p-[22px] flex flex-col gap-3.5 flex-1">
        <p class="m-0 font-semibold text-[18px] leading-[1.35]">{{ $course->title }}</p>
        <p class="m-0 flex flex-wrap gap-x-3.5 gap-y-1.5 text-[14px] text-acpm-muted">
            @php $metaParts = 0; @endphp
            @if($course->cpd_credits > 0)<span>{{ $course->cpd_label }}</span>@php $metaParts++; @endphp @endif
            @if($course->duration_label)@if($metaParts)<span aria-hidden="true">·</span>@endif<span>{{ $course->duration_label }}</span>@php $metaParts++; @endphp @endif
            @if($rating)@if($metaParts)<span aria-hidden="true">·</span>@endif<span class="text-acpm-ink"><span class="text-acpm-gold">★</span> {{ number_format($rating, 1) }}</span>@endif
        </p>
        <div class="mt-auto pt-3.5 border-t border-acpm-line flex flex-col items-start gap-1 @[16rem]:flex-row @[16rem]:justify-between @[16rem]:items-center @[16rem]:gap-3">
            <span class="font-bold text-[17px] whitespace-nowrap">
                @if($course->sale_price_cents !== null && $course->sale_price_cents < $course->price_cents && ! $course->isFree())
                    <s class="text-acpm-muted font-normal text-[14px] mr-1">{{ money($course->price_cents) }}</s>
                @endif
                {{ $course->price_label }}
                @if(! $course->isFree() && ($vatSuffix = \App\Support\Vat::priceSuffix(\App\Support\Vat::forCourse($course))))<span class="text-acpm-muted font-normal text-[13px]">{{ $vatSuffix }}</span>@endif
            </span>
            <span class="text-[14px] font-semibold text-acpm-link group-hover:underline whitespace-nowrap">View programme →</span>
        </div>
    </div>
</a>
