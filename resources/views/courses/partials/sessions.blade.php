@php
    // the sessions of a programme made of scheduled sessions, such as the Candidate Mentorship Hour
    $ps = app(\App\Services\ProgrammeSessions::class);
    $settings = \App\Services\ProgrammeSessions::settings($course);
    $upcoming = $ps->upcoming($course);
    $past = $ps->past($course);
    $user = auth()->user();
    $mode = $settings['registration'];
    $enrolled = $ps->isEnrolled($user, $course);
    $mine = $user ? \App\Models\SessionRegistration::where('user_id', $user->id)->pluck('live_session_id')->all() : [];
    $showPresenters = (bool) $settings['show_presenters'];
@endphp
<div id="sessions" class="flex flex-col gap-5 scroll-mt-6" x-data="{ tab: 'upcoming' }">
    <div class="flex flex-wrap justify-between items-end gap-3">
        <div>
            <h2 class="m-0 font-heading font-semibold text-[30px]">Sessions</h2>
            <p class="m-0 mt-1 text-acpm-muted">
                @if($mode === 'once')
                    {{ $enrolled ? 'You are registered for every session. Join links open '.$settings['join_minutes_before'].' minutes before each one.' : 'Register once to join every session.' }}
                @elseif($mode === 'pick')
                    {{ $enrolled ? 'Choose the sessions you will attend.' : 'Register, then choose the sessions you will attend.' }}
                @else
                    Register for each session you would like to attend.
                @endif
            </p>
        </div>
        @if($settings['presenter_form_id'])
            <a href="{{ route('programmes.presenters', $course) }}" class="btn btn-outline btn-md">Present a session</a>
        @endif
    </div>

    <div class="flex gap-0 border-b border-acpm-line" role="tablist">
        <button type="button" role="tab" @click="tab = 'upcoming'" :aria-selected="(tab === 'upcoming').toString()" class="px-5 py-3 font-semibold text-[15px] border-b-2 -mb-px" :class="tab === 'upcoming' ? 'border-acpm-navy text-acpm-ink' : 'border-transparent text-acpm-muted'">Upcoming ({{ $upcoming->count() }})</button>
        <button type="button" role="tab" @click="tab = 'past'" :aria-selected="(tab === 'past').toString()" class="px-5 py-3 font-semibold text-[15px] border-b-2 -mb-px" :class="tab === 'past' ? 'border-acpm-navy text-acpm-ink' : 'border-transparent text-acpm-muted'">Past sessions ({{ $past->count() }})</button>
    </div>

    @foreach(['upcoming' => $upcoming, 'past' => $past] as $which => $list)
        <div x-show="tab === '{{ $which }}'" @if($which === 'past') x-cloak @endif class="flex flex-col gap-3">
            @forelse($list as $s)
                @php
                    $presenters = $showPresenters ? $s->presenters->whereIn('status', ['confirmed', 'delivered'])->where('show_publicly', true) : collect();
                    [$canWatch, $why] = $which === 'past' ? $ps->recordingAccess($user, $s) : [false, null];
                    $registered = $mode === 'once' ? $enrolled : in_array($s->id, $mine, true);
                @endphp
                <article class="border border-acpm-line bg-white flex flex-col sm:flex-row">
                    <div class="sm:w-[120px] shrink-0 bg-acpm-surface border-b sm:border-b-0 sm:border-r border-acpm-line p-4 flex sm:flex-col items-baseline sm:items-start gap-2 sm:gap-0">
                        <span class="text-[13px] font-semibold uppercase tracking-[1px] text-acpm-muted">{{ $s->starts_at->format('D') }}</span>
                        <span class="font-heading text-[30px] font-semibold leading-none">{{ $s->starts_at->format('j') }}</span>
                        <span class="text-[14px] font-semibold">{{ $s->starts_at->format('M Y') }}</span>
                        <span class="text-[13px] text-acpm-muted sm:mt-2">{{ $s->starts_at->format('H:i') }}@if($s->ends_at)–{{ $s->ends_at->format('H:i') }}@endif</span>
                    </div>
                    <div class="flex-1 min-w-0 p-5 flex flex-col gap-3">
                        <div class="flex flex-wrap gap-2 items-center">
                            @if($s->practice_area)<span class="chip chip-muted">{{ $s->practice_area }}</span>@endif
                            @if($s->session_type)<span class="text-[13px] text-acpm-muted">{{ $s->session_type }}</span>@endif
                            @if($registered && $which === 'upcoming')<span class="chip chip-success">Registered</span>@endif
                        </div>
                        @if($s->topic_one || $s->topic_two)
                            <div class="flex flex-col gap-1.5">
                                @foreach(array_filter(['First hour' => $s->topic_one, 'Second hour' => $s->topic_two]) as $hour => $topic)
                                    <p class="m-0 text-[16px]"><span class="text-acpm-muted text-[13px] font-semibold mr-1">{{ $hour }}</span> <strong>{{ $topic }}</strong></p>
                                @endforeach
                            </div>
                        @else
                            <p class="m-0 text-[17px] font-semibold">{{ $s->title }}</p>
                        @endif
                        @if($s->application)<p class="m-0 text-[14px] text-acpm-muted"><span class="font-semibold text-acpm-ink">Application:</span> {{ $s->application }}</p>@endif
                        @if($presenters->isNotEmpty())
                            <div class="flex flex-wrap gap-4 pt-1">
                                @foreach($presenters as $p)
                                    <div class="flex items-center gap-3">
                                        @if($p->photoUrl())<img src="{{ $p->photoUrl() }}" alt="" class="w-11 h-11 object-cover">@endif
                                        <div class="text-[14px] leading-snug">
                                            <strong>{{ $p->name }}</strong>@if($p->designation) <span class="text-acpm-muted">{{ $p->designation }}</span>@endif
                                            @if($p->organisation)<span class="block text-acpm-muted text-[13px]">{{ $p->organisation }}</span>@endif
                                        </div>
                                    </div>
                                @endforeach
                            </div>
                        @endif
                        <div class="flex flex-wrap gap-2 items-center pt-1">
                            @if($which === 'upcoming')
                                @if($ps->canJoinNow($user, $s))
                                    <a href="{{ $s->join_url }}" target="_blank" rel="noopener" class="btn btn-primary btn-sm">Join now</a>
                                @endif
                                @if($mode !== 'once' && $user && ! $registered)
                                    <form method="POST" action="{{ route('sessions.register', $s) }}">@csrf<button class="btn btn-primary btn-sm">Register for this session</button></form>
                                @elseif($mode !== 'once' && $registered)
                                    <form method="POST" action="{{ route('sessions.unregister', $s) }}">@csrf @method('DELETE')<button class="btn btn-outline btn-sm">Cancel my place</button></form>
                                @elseif($mode !== 'once' && ! $user)
                                    <a href="{{ route('login', ['redirect' => route('courses.show', $course).'#sessions']) }}" class="btn btn-outline btn-sm">Sign in to register</a>
                                @endif
                                <a href="{{ route('sessions.ics', $s) }}" class="btn btn-outline btn-sm">Add to calendar</a>
                            @elseif($canWatch)
                                <a href="{{ $s->lesson->stepUrl() }}" class="btn btn-primary btn-sm">Watch the recording</a>
                            @elseif($settings['recordings'] !== 'nobody')
                                <span class="text-[14px] text-acpm-muted">🔒 {{ $why }}</span>
                            @endif
                        </div>
                    </div>
                </article>
            @empty
                <p class="m-0 text-acpm-muted">{{ $which === 'upcoming' ? 'No upcoming sessions at the moment.' : 'No past sessions yet.' }}</p>
            @endforelse
        </div>
    @endforeach
</div>
