@php
    $fmt = fn ($n) => rtrim(rtrim(number_format((float) $n, 2), '0'), '.');
    $cpdPct = $cpdTarget ? min(100, (int) round($cpd / $cpdTarget * 100)) : 0;
    $membership = $user->membership_status ?: ($user->is_member ? 'Active' : ($user->member_no ? 'Due' : null));
@endphp
<x-layout.account title="My learning" :heading="'Welcome back, '.($user->first_name ?: $user->name)">
    <x-slot:actions>
        <a href="{{ route('catalogue') }}" class="btn btn-primary btn-md">Find a programme</a>
    </x-slot:actions>

    @unless($user->hasVerifiedEmail())
        <div class="alert alert-warn flex flex-wrap items-center justify-between gap-3">
            <span>Please verify your email address so we can send your certificates.</span>
            <form method="POST" action="{{ route('verification.send') }}">@csrf<button class="font-semibold underline">Resend link</button></form>
        </div>
    @endunless

    @foreach($invitations as $m)
        <div class="alert alert-info flex flex-wrap items-center justify-between gap-3">
            <span><strong>{{ $m->company->name }}</strong> added you to its corporate account. If you accept, it can see your progress and certificates for training it pays for.</span>
            <form method="POST" action="{{ route('company.respond', $m) }}" class="flex gap-2">@csrf<button name="answer" value="accept" class="btn btn-primary btn-sm">Accept</button><button name="answer" value="leave" class="btn btn-outline btn-sm">Decline</button></form>
        </div>
    @endforeach
    @if($grants->isNotEmpty())
        <a href="{{ route('my-learning.access') }}" class="card card-hover p-6 flex flex-wrap items-center justify-between gap-4 no-underline text-acpm-ink hover:text-acpm-ink !border-l-4 !border-l-acpm-gold">
            <span><span class="block font-heading text-[22px] font-semibold">You have programmes to choose</span>
                @foreach($grants->take(3) as $g)<span class="block text-[15px] text-acpm-muted">{{ ucfirst($g->summary) }}, from {{ $g->company?->name ?? 'ACPM' }}{{ $g->remaining() === null ? '' : ' · '.$g->remaining().' left' }}</span>@endforeach</span>
            <span class="btn btn-primary btn-sm">Choose now</span>
        </a>
    @endif

    <div class="flex flex-wrap items-start gap-8">
        <div class="flex-[999_1_600px] min-w-0 flex flex-col gap-8">

            {{-- Stat tiles --}}
            <div class="grid gap-4" style="grid-template-columns: repeat(auto-fit, minmax(150px, 1fr))">
                <div class="card p-6 flex flex-col gap-1">
                    <p class="m-0 text-[14px] text-acpm-muted">CPD credits this cycle</p>
                    <div class="flex items-center justify-between gap-3">
                        <p class="m-0 font-heading text-[36px] font-semibold leading-[1.2]">{{ $fmt($cpd) }}</p>
                        <div class="relative w-[48px] h-[48px] shrink-0" title="{{ $cpdPct }}% of your annual target">
                            <svg viewBox="0 0 36 36" class="w-full h-full -rotate-90" aria-hidden="true"><circle cx="18" cy="18" r="15.9" fill="none" stroke="#DDE3EA" stroke-width="3.6"/><circle cx="18" cy="18" r="15.9" fill="none" stroke="#17663A" stroke-width="3.6" stroke-dasharray="{{ $cpdPct }} 100"/></svg>
                            <span class="absolute inset-0 flex items-center justify-center text-[11px] font-bold">{{ $cpdPct }}%</span>
                        </div>
                    </div>
                    <p class="m-0 text-[13px] text-acpm-muted">of {{ $cpdTarget }} required</p>
                </div>
                <div class="card p-6 flex flex-col gap-1">
                    <p class="m-0 text-[14px] text-acpm-muted">In progress</p>
                    <p class="m-0 font-heading text-[36px] font-semibold leading-[1.2]">{{ $inProgress->count() }}</p>
                    <p class="m-0 text-[13px] text-acpm-muted">{{ \Illuminate\Support\Str::plural('programme', $inProgress->count()) }} · {{ $completedCount }} completed</p>
                </div>
                <div class="card p-6 flex flex-col gap-1">
                    <p class="m-0 text-[14px] text-acpm-muted">Certificates earned</p>
                    <p class="m-0 font-heading text-[36px] font-semibold leading-[1.2]">{{ $certificateCount }}</p>
                    <p class="m-0 text-[13px] text-acpm-muted">PrivySeal verified</p>
                </div>
                <div class="card p-6 flex flex-col gap-1">
                    <p class="m-0 text-[14px] text-acpm-muted">Learning streak</p>
                    <p class="m-0 font-heading text-[36px] font-semibold leading-[1.2] flex items-center gap-2">{{ $streak }} <span class="text-[22px]" aria-hidden="true">{{ $streak >= 3 ? '🔥' : '' }}</span></p>
                    <p class="m-0 text-[13px] text-acpm-muted">{{ $streak === 1 ? 'day' : 'days' }} in a row</p>
                </div>
            </div>

            {{-- Continue learning --}}
            <section class="flex flex-col gap-4">
                <h2 class="h-app">Continue learning</h2>
                @if($inProgress->isNotEmpty())
                    <div class="grid gap-4" style="grid-template-columns: repeat(auto-fill, minmax(300px, 1fr))">
                        @foreach($inProgress->take(6) as $e)<x-progress-card :enrolment="$e" />@endforeach
                    </div>
                @else
                    <div class="card p-8 flex flex-wrap items-center justify-between gap-4">
                        <div><p class="m-0 font-semibold text-[18px]">Nothing in progress</p><p class="m-0 text-acpm-muted">Browse the catalogue to start your next programme.</p></div>
                        <a href="{{ route('catalogue') }}" class="btn btn-outline btn-md">Browse programmes</a>
                    </div>
                @endif
            </section>

            {{-- Certificates --}}
            <section class="flex flex-col gap-4">
                <div class="flex flex-wrap justify-between items-baseline gap-2">
                    <h2 class="h-app">My certificates</h2>
                    <a href="{{ route('my-learning.cpd-pdf') }}" class="link-strong text-[15px]">Download CPD record (PDF)</a>
                </div>
                <div class="overflow-x-auto bg-white border border-acpm-line">
                    <table class="table-acpm min-w-[620px]">
                        <thead><tr><th scope="col" class="w-[44%]">Programme</th><th scope="col" class="w-[18%]">Completed</th><th scope="col" class="w-[14%]">CPD credits</th><th scope="col" class="w-[24%] !text-right">Certificate</th></tr></thead>
                        <tbody>
                            @forelse($certificates as $c)
                                <tr>
                                    <th scope="row" class="font-semibold">{{ $c->course_title }}</th>
                                    <td class="text-acpm-muted">{{ $c->issued_at->format('j M Y') }}</td>
                                    <td>{{ $fmt($c->cpd_credits) }}</td>
                                    <td class="text-right whitespace-nowrap"><a href="{{ route('certificates.download', $c) }}" class="link-strong">Download</a> · <a href="{{ route('certificates.verify', $c->number) }}" class="link-strong" target="_blank">Verify</a></td>
                                </tr>
                            @empty
                                <tr><td colspan="4" class="text-acpm-muted text-center !py-10">Complete a programme to earn your first PrivySeal certificate.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
                @if($certificateCount > 5)<a href="{{ route('my-learning.certificates') }}" class="link-strong text-[15px]">View all {{ $certificateCount }} certificates →</a>@endif
            </section>

            {{-- Activity heatmap --}}
            <section class="flex flex-col gap-4">
                <div class="flex flex-wrap justify-between items-baseline gap-2">
                    <h2 class="h-app">Learning activity</h2>
                    <span class="text-[14px] text-acpm-muted">Last 6 months</span>
                </div>
                <div class="card p-6 overflow-x-auto" x-data x-init="$el.scrollLeft = $el.scrollWidth">
                    @php $start = now()->subWeeks(25)->startOfWeek(); @endphp
                    <div class="flex gap-[3px] min-w-[560px]" aria-label="Daily learning activity heatmap">
                        @for($w = 0; $w < 26; $w++)
                            <div class="flex-1 flex flex-col gap-[3px]">
                                @for($d = 0; $d < 7; $d++)
                                    @php
                                        $day = $start->copy()->addDays($w * 7 + $d);
                                        $n = $activity[$day->toDateString()] ?? 0;
                                        $bg = $day->isFuture() ? 'transparent' : ($n === 0 ? '#EEF1F5' : ($n < 2 ? '#B9DCC6' : ($n < 4 ? '#5FAE80' : '#17663A')));
                                    @endphp
                                    <span class="block w-full aspect-square" style="background: {{ $bg }}" title="{{ $day->format('D j M') }}: {{ $n }} {{ $n === 1 ? 'step' : 'steps' }} completed"></span>
                                @endfor
                            </div>
                        @endfor
                    </div>
                    <div class="flex items-center gap-2 mt-4 text-[12px] text-acpm-muted">Less @foreach(['#EEF1F5', '#B9DCC6', '#5FAE80', '#17663A'] as $c)<span class="w-[12px] h-[12px] inline-block" style="background: {{ $c }}"></span>@endforeach More</div>
                </div>
            </section>
        </div>

        {{-- Sidebar --}}
        <aside class="flex-[1_1_300px] lg:max-w-[360px] flex flex-col gap-4">
            <div class="card p-7 flex flex-col gap-[18px]">
                <div class="flex items-center gap-4">
                    @if($user->avatar)
                        <img src="{{ media_url($user->avatar) }}" alt="" class="w-[60px] h-[60px] rounded-full object-cover">
                    @else
                        <span class="w-[60px] h-[60px] rounded-full bg-acpm-navy text-white flex items-center justify-center font-heading font-semibold text-[20px]">{{ $user->initials }}</span>
                    @endif
                    <div class="min-w-0"><p class="m-0 font-semibold text-[18px] truncate">{{ $user->name }}</p><p class="m-0 text-[14px] text-acpm-muted">{{ $user->membership_grade ?: 'Learner' }}@if($user->member_no) · {{ $user->member_no }}@endif</p></div>
                </div>
                <div class="h-px bg-acpm-line"></div>
                <div class="flex flex-col gap-2.5 text-[15px]">
                    <p class="m-0 flex justify-between gap-3"><span class="text-acpm-muted">Email</span><span class="truncate">{{ $user->email }}</span></p>
                    <p class="m-0 flex justify-between gap-3"><span class="text-acpm-muted">Council</span><span>{{ $user->council ?: '—' }}</span></p>
                    <p class="m-0 flex justify-between gap-3"><span class="text-acpm-muted">Reg. no.</span><span>{{ $user->council_reg_no ?: '—' }}</span></p>
                </div>
                <a href="{{ route('account.profile') }}" class="btn btn-outline btn-sm">Edit profile</a>
            </div>

            <div class="bg-acpm-gold text-acpm-ink p-7 flex flex-col gap-3">
                <p class="m-0 text-[13px] font-bold tracking-[1px]">{{ now()->year }} MEMBERSHIP</p>
                <p class="m-0 font-heading text-[22px] font-semibold leading-[1.25]">{{ $membership ? 'Status: '.ucfirst($membership) : 'You are not an ACPM member yet' }}</p>
                <a href="{{ route('membership.renew') }}" target="_blank" rel="noopener" class="btn btn-ink btn-sm">{{ $membership ? 'Pay renewal' : 'See membership options' }}</a>
            </div>

            <div class="card p-7 flex flex-col gap-3">
                <p class="m-0 text-[13px] font-semibold tracking-[1px] text-acpm-muted">UPCOMING LIVE SESSIONS</p>
                @forelse($sessions as $s)
                    <div class="flex flex-col gap-1 {{ ! $loop->last ? 'pb-3 border-b border-acpm-line' : '' }}">
                        <p class="m-0 font-semibold">{{ $s->title }}</p>
                        <p class="m-0 text-[14px] text-acpm-muted">{{ $s->starts_at->format('D j M') }} · {{ $s->starts_at->format('H:i') }} · {{ $s->venue }}</p>
                        <div class="flex gap-4 text-[15px]">
                            <a href="{{ route('sessions.ics', $s) }}" class="link-strong">Add to calendar</a>
                            @if($s->join_url && $s->starts_at->subMinutes(30)->isPast())<a href="{{ $s->join_url }}" target="_blank" rel="noopener" class="link-strong">Join now</a>@endif
                        </div>
                    </div>
                @empty
                    <p class="m-0 text-[14px] text-acpm-muted">No upcoming sessions for your programmes.</p>
                @endforelse
            </div>

            @if($badges->isNotEmpty())
                <div class="card p-7 flex flex-col gap-4">
                    <div class="flex justify-between items-baseline"><p class="m-0 text-[13px] font-semibold tracking-[1px] text-acpm-muted">RECENT BADGES</p><a href="{{ route('my-learning.achievements') }}" class="text-[14px] font-semibold">All</a></div>
                    <div class="grid grid-cols-4 gap-3">
                        @foreach($badges as $b)<x-badge-icon :badge="$b" earned />@endforeach
                    </div>
                </div>
            @endif

            <a href="{{ route('company.index') }}" class="card card-hover p-6 flex items-center justify-between no-underline text-acpm-ink hover:text-acpm-ink">
                <span><span class="block font-semibold">{{ $company ? $company->name : 'Corporate accounts' }}</span><span class="text-[14px] text-acpm-muted">{{ $company ? (\App\Models\Company::managedBy($user)->whereKey($company->id)->exists() ? 'Staff, tokens and progress' : 'Your corporate account') : 'Join your company or open an account' }}</span></span><span class="text-acpm-link font-semibold">→</span>
            </a>

            @if($teams)
                <a href="{{ route('team.index') }}" class="card card-hover p-6 flex items-center justify-between no-underline text-acpm-ink hover:text-acpm-ink">
                    <span><span class="block font-semibold">Team dashboard</span><span class="text-[14px] text-acpm-muted">Manage seats and track progress</span></span><span class="text-acpm-link font-semibold">→</span>
                </a>
            @endif
        </aside>
    </div>
</x-layout.account>
