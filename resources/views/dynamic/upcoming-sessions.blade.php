@php
    $sessions = \App\Models\LiveSession::with('course')->where('starts_at', '>=', now())->orderBy('starts_at')->limit((int) ($attrs['limit'] ?? 4))->get();
@endphp
@if($sessions->isEmpty())
    <p class="text-acpm-muted">No live sessions are scheduled right now.</p>
@else
    <div class="grid gap-4" style="grid-template-columns: repeat(auto-fill, minmax(260px, 1fr))">
        @foreach($sessions as $s)
            <div class="card p-6 flex gap-5">
                <div class="shrink-0 w-[64px] text-center border border-acpm-line">
                    <div class="bg-acpm-navy text-white text-[12px] font-semibold py-1 uppercase">{{ $s->starts_at->format('M') }}</div>
                    <div class="font-heading text-[28px] font-semibold py-1">{{ $s->starts_at->format('j') }}</div>
                </div>
                <div class="min-w-0 flex flex-col gap-1">
                    <p class="m-0 font-semibold leading-snug">{{ $s->title }}</p>
                    <p class="m-0 text-[14px] text-acpm-muted">{{ $s->starts_at->format('D, H:i') }} · {{ $s->venue }}@if($s->cpd_credits) · {{ rtrim(rtrim(number_format($s->cpd_credits, 2), '0'), '.') }} CPD @endif</p>
                    <div class="flex gap-4 pt-1 text-[14px]">
                        @if($s->course)<a class="link-strong" href="{{ route('courses.show', $s->course) }}">Details</a>@endif
                        <a class="link-strong" href="{{ route('sessions.ics', $s) }}">Add to calendar</a>
                    </div>
                </div>
            </div>
        @endforeach
    </div>
@endif
