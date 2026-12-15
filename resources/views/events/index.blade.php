<x-layout.app title="Events" description="Upcoming ACPM summits, masterclasses and webinars for construction project managers.">
    <section class="bg-acpm-surface border-b border-acpm-line">
        <div class="container-site pt-14 pb-12 flex flex-col gap-4">
            <x-breadcrumb :items="[['Events', null]]" />
            <h1 class="h-page">Events</h1>
            <p class="m-0 max-w-[640px] text-acpm-muted text-[18px]">Upcoming ACPM summits, masterclasses and webinars.</p>
        </div>
    </section>
    <section class="container-site pt-12 pb-24 flex flex-col gap-6">
        @forelse($events as $event)
            @php
                $place = implode(', ', array_unique(array_filter([$event->venue, $event->city])));
                $until = $event->ends_at?->format($event->starts_at && $event->ends_at->isSameDay($event->starts_at) ? 'H:i' : 'j F Y, H:i');
            @endphp
            <article class="card flex flex-col lg:flex-row lg:items-center gap-6 p-7">
                <div class="flex-1 min-w-0 flex flex-col gap-2">
                    <p class="eyebrow">{{ $event->starts_at?->format('j F Y') ?? 'Date to be confirmed' }}</p>
                    <h2 class="m-0 font-heading text-[24px] font-semibold leading-[1.2]">{{ $event->title }}</h2>
                    @if($event->subtitle)<p class="m-0 font-semibold">{{ $event->subtitle }}</p>@endif
                    @if($event->starts_at)<p class="m-0 text-[15px] text-acpm-muted">{{ $event->starts_at->format('l, H:i') }}{{ $until ? ' – '.$until : '' }}{{ $place ? ' · '.$place : '' }}</p>@endif
                    @if($event->summary)<p class="m-0 text-[16px]">{{ \Illuminate\Support\Str::limit($event->summary, 260) }}</p>@endif
                </div>
                <a href="{{ route('events.register', $event) }}" target="_blank" rel="noopener" class="btn btn-primary" aria-label="Register for {{ $event->title }}">Register</a>
            </article>
        @empty
            <p class="m-0 text-acpm-muted">There are no upcoming events at the moment. Please check back soon.</p>
        @endforelse
    </section>
</x-layout.app>
