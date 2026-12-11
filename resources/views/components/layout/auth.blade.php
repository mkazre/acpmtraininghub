@props(['title', 'heading', 'intro' => null])
<x-layout.app :title="$title" noindex>
    <section class="bg-acpm-surface">
        <div class="max-w-[1240px] mx-auto px-5 sm:px-10 py-14 lg:py-20 flex flex-wrap items-stretch gap-0">
            <div class="hidden lg:flex flex-[1_1_440px] bg-acpm-navy text-white p-12 flex-col justify-between relative overflow-hidden">
                <div class="absolute -right-24 -bottom-24 w-[360px] h-[360px] rounded-full bg-white/[.05]"></div>
                <div class="absolute right-16 top-20 w-[140px] h-[140px] rounded-full bg-acpm-gold/25"></div>
                <div class="relative flex flex-col gap-5">
                    <p class="eyebrow !text-acpm-gold-light">ACPM TRAINING HUB</p>
                    <p class="m-0 font-heading font-semibold text-[38px] leading-[1.1] tracking-[-.6px]">CPD should build your career, not merely fill your compliance record.</p>
                </div>
                <ul class="relative m-0 p-0 list-none flex flex-col gap-4 text-acpm-on-navy">
                    @foreach(['Competency-aligned, cross-council CPD', 'Learn live or online, at your own pace', 'Verifiable PrivySeal digital certificates', 'Your full CPD record in one place'] as $point)
                        <li class="flex gap-3"><svg aria-hidden="true" width="20" height="20" viewBox="0 0 20 20" fill="none" stroke="#E2D6B4" stroke-width="2" class="shrink-0 mt-0.5"><path d="M4 10.5 8 14.5 16 5.5"/></svg>{{ $point }}</li>
                    @endforeach
                </ul>
            </div>
            <div class="flex-[1_1_460px] bg-white border border-acpm-line lg:border-l-0 p-8 sm:p-12 flex flex-col gap-7">
                <div class="flex flex-col gap-2">
                    <h1 class="m-0 font-heading font-semibold text-[36px] leading-[1.1] tracking-[-.6px]">{{ $heading }}</h1>
                    @if($intro)<p class="m-0 text-acpm-muted">{{ $intro }}</p>@endif
                </div>
                {{ $slot }}
            </div>
        </div>
    </section>
</x-layout.app>
