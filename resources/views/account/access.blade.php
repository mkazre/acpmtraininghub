<x-layout.account title="My access" heading="Choose your programmes">
    @forelse($grants as $g)
        @php $courses = $g->coveredCourses()->with('category')->orderBy('title')->get(); $left = $g->remaining(); @endphp
        <section class="flex flex-col gap-4">
            <div class="card p-6 flex flex-wrap items-center justify-between gap-4 !border-l-4 !border-l-acpm-gold">
                <div>
                    <p class="m-0 text-[14px] text-acpm-muted">From {{ $g->company?->name ?? 'ACPM' }}</p>
                    <p class="m-0 font-heading text-[24px] font-semibold">{{ ucfirst($g->summary) }}</p>
                    @if($g->use_by || $g->access_until)<p class="m-0 text-[14px] text-acpm-muted">{{ $g->use_by ? 'Choose before '.$g->use_by->format('j F Y').'. ' : '' }}{{ $g->access_until ? 'Programmes stay open until '.$g->access_until->format('j F Y').'.' : '' }}</p>@endif
                </div>
                <p class="m-0 font-heading text-[28px] font-semibold">{{ $left === null ? 'No limit' : $left.' left' }}</p>
            </div>
            <div class="bg-white border border-acpm-line divide-y divide-acpm-line">
                @forelse($courses as $c)
                    <div class="px-5 py-4 flex flex-wrap items-center justify-between gap-3">
                        <div class="flex-1 min-w-[220px]"><a href="{{ route('courses.show', $c) }}" class="font-semibold">{{ $c->title }}</a><p class="m-0 text-[14px] text-acpm-muted">{{ implode(' · ', array_filter([$c->category?->name, $c->cpd_credits > 0 ? $c->cpd_label : null])) }}</p></div>
                        @if(isset($mine[$c->id]))<a href="{{ route('courses.resume', $c) }}" class="btn btn-outline btn-sm">Continue</a>
                        @else<form method="POST" action="{{ route('courses.start', $c) }}" @if($left !== null) onsubmit="return confirm(@js('Use 1 of your '.$left.' for “'.$c->title.'”?'))" @endif>@csrf<input type="hidden" name="grant" value="{{ $g->id }}"><button class="btn btn-primary btn-sm">Start</button></form>@endif
                    </div>
                @empty
                    <p class="m-0 p-6 text-acpm-muted">No programmes to choose from at the moment. New ones appear here as soon as they are published.</p>
                @endforelse
            </div>
        </section>
    @empty
        <div class="card p-8"><p class="m-0 font-semibold text-[18px]">Nothing to choose right now</p><p class="m-0 text-acpm-muted">When ACPM or your company gives you access to programmes, you choose them here.</p></div>
    @endforelse

    @if($past->isNotEmpty())
        <section class="flex flex-col gap-4">
            <h2 class="h-app">Already chosen</h2>
            <div class="bg-white border border-acpm-line divide-y divide-acpm-line">
                @foreach($past as $g)@foreach($g->uses as $use)
                    <div class="px-5 py-3 flex flex-wrap justify-between gap-3"><a href="{{ route('courses.show', $use->course) }}" class="font-semibold">{{ $use->course->title }}</a><span class="text-[14px] text-acpm-muted">{{ $use->created_at->format('j M Y') }} · {{ $g->company?->name ?? 'ACPM' }}</span></div>
                @endforeach @endforeach
            </div>
        </section>
    @endif
</x-layout.account>
