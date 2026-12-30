@php
    $who = $eligibility['who'] ?? 'anyone';
    $grades = array_filter((array) ($eligibility['grades'] ?? []));
@endphp
<x-layout.app :title="'Present a session · '.$course->title" active="programmes">
    <section class="bg-acpm-navy text-white">
        <div class="container-site pt-14 pb-16 flex flex-col gap-5">
            <x-breadcrumb dark :items="[['Programmes', route('catalogue')], [$course->title, route('courses.show', $course)], ['Present a session', null]]" />
            <h1 class="m-0 max-w-[760px] font-heading font-semibold text-[clamp(32px,4.4vw,48px)] leading-[1.08] tracking-[-1px]">Present a session</h1>
            <p class="m-0 max-w-[680px] text-[18px] text-acpm-on-navy">{{ $course->title }}: choose a date and topic, tell us about yourself, and ACPM confirms your booking.</p>
            @if($form)
                <div class="flex flex-wrap gap-3 pt-1">
                    <a href="{{ route('forms.show', $form->slug) }}" class="btn btn-gold">Apply to present</a>
                    <a href="#topics" class="btn btn-ghost-light">See the open topics</a>
                </div>
            @endif
        </div>
    </section>

    <section>
        <div class="container-site py-14 flex flex-wrap gap-12 items-start">
            <div class="flex-[999_1_560px] min-w-0 flex flex-col gap-12">
                @if($settings['presenter_intro'])
                    <div class="prose-acpm max-w-none">{!! $settings['presenter_intro'] !!}</div>
                @endif

                <div id="topics" class="flex flex-col gap-4 scroll-mt-6">
                    <h2 class="m-0 font-heading font-semibold text-[30px]">Dates and topics</h2>
                    <p class="m-0 text-acpm-muted">First come, first served. Each session has two one-hour topics. You can present one hour or both.</p>
                    <div class="flex flex-col gap-2">
                        @forelse($upcoming as $s)
                            @php $state = $sessions->availabilityLabel($s); @endphp
                            <div class="border border-acpm-line p-4 flex flex-col sm:flex-row gap-3 sm:gap-6 {{ $state === 'Taken' ? 'bg-acpm-surface opacity-75' : 'bg-white' }}">
                                <div class="sm:w-[150px] shrink-0">
                                    <p class="m-0 font-semibold">{{ $s->starts_at->format('D j M Y') }}</p>
                                    <span class="chip mt-1.5 {{ match ($state) { 'Open' => 'chip-success', 'Taken' => 'chip-muted', default => 'chip-warn' } }}">{{ $state }}</span>
                                </div>
                                <div class="flex-1 min-w-0 flex flex-col gap-1 text-[15px]">
                                    @if($s->practice_area)<p class="m-0 text-[13px] text-acpm-muted font-semibold uppercase tracking-[.5px]">{{ $s->practice_area }}</p>@endif
                                    @if($s->topic_one)<p class="m-0"><span class="text-acpm-muted text-[13px]">First hour:</span> {{ $s->topic_one }}</p>@endif
                                    @if($s->topic_two)<p class="m-0"><span class="text-acpm-muted text-[13px]">Second hour:</span> {{ $s->topic_two }}</p>@endif
                                    @if($s->lead_profile || $s->co_profile)
                                        <p class="m-0 text-[13px] text-acpm-muted">Suggested presenters: {{ collect([$s->lead_profile, $s->co_profile])->filter()->implode(' · ') }}</p>
                                    @endif
                                </div>
                            </div>
                        @empty
                            <p class="m-0 text-acpm-muted">No dates are open at the moment.</p>
                        @endforelse
                    </div>
                    @if($reserve = array_filter((array) $settings['reserve_topics']))
                        <details class="border border-acpm-line bg-white">
                            <summary class="px-4 py-3 font-semibold cursor-pointer">Reserve topics ({{ count($reserve) }})</summary>
                            <ul class="m-0 px-8 pb-4 flex flex-col gap-1 text-[15px]">
                                @foreach($reserve as $r)
                                    <li>{{ collect([$r['topic_one'] ?? null, $r['topic_two'] ?? null])->filter()->implode(' / ') }}@if(! empty($r['practice_area'])) <span class="text-acpm-muted text-[13px]">· {{ $r['practice_area'] }}</span>@endif</li>
                                @endforeach
                            </ul>
                        </details>
                    @endif
                </div>
            </div>

            <aside class="flex-[1_1_320px] lg:max-w-[380px] w-full bg-white border border-acpm-line p-7 flex flex-col gap-4 lg:sticky lg:top-6">
                <h2 class="m-0 font-heading font-semibold text-[22px]">Who may present</h2>
                @if($who === 'members')
                    <p class="m-0 text-[15px]">
                        {{ ($grades ? 'ACPM members with one of these grades: '.implode(', ', $grades) : 'Active ACPM members').(! empty($eligibility['committee']) ? ', and ACPM committee members' : '') }}.
                    </p>
                @elseif($who === 'signed_in')
                    <p class="m-0 text-[15px]">Anyone with an ACPM Training Hub account.</p>
                @else
                    <p class="m-0 text-[15px]">Anyone may apply. ACPM reviews every application.</p>
                @endif
                @if(! empty($eligibility['message']))<p class="m-0 text-[14px] text-acpm-muted whitespace-pre-line">{{ $eligibility['message'] }}</p>@endif
                @if(! $form)
                    <p class="m-0 text-[14px] text-acpm-muted">Applications are not open yet.</p>
                @elseif(! auth()->check() && $who !== 'anyone')
                    <p class="m-0 text-[14px] text-acpm-muted">Sign in so the system can check your membership.</p>
                    <a href="{{ route('login', ['redirect' => route('forms.show', $form->slug)]) }}" class="btn btn-primary">Sign in to apply</a>
                @elseif($refusal)
                    <div class="alert alert-warn text-[14px]">Your account does not meet this requirement. If your membership was renewed recently, please contact ACPM.</div>
                @else
                    <a href="{{ route('forms.show', $form->slug) }}" class="btn btn-primary">Apply to present</a>
                @endif
                <a href="{{ route('courses.show', $course) }}#sessions" class="link-strong text-[14px]">Back to the programme</a>
            </aside>
        </div>
    </section>
</x-layout.app>
