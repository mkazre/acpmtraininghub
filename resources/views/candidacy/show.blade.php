@php
    $programme = \App\Services\Candidacy\CandidacyService::setting('programme_name', 'Structured Candidacy Programme');
    $own = $viewer === 'candidate';
    $base = $own ? route('candidacy.show') : route('candidacy.case', $candidate);
    $cov = $summary['coverage'];
    $next = $summary['next'];
    $fmt = fn ($n) => rtrim(rtrim(number_format((float) $n, 2), '0'), '.');
@endphp
<x-layout.account :title="$programme" :heading="$own ? 'My candidacy' : $candidate->name" :eyebrow="$own ? $programme : 'Candidacy workspace · '.($viewer === 'mentor' ? 'Mentor' : 'Workplace supervisor')">
    <x-slot:actions>
        <div class="flex flex-wrap gap-2 items-center">
            <span class="chip chip-muted">{{ $candidate->reference }}</span>
            @if($candidate->status === 'closed')<span class="chip chip-danger">Case closed</span>@endif
            @if($viewer !== 'supervisor')
                <a href="{{ $own ? route('candidacy.pack') : route('candidacy.case-pack', $candidate) }}" class="btn btn-outline btn-md">Download evidence pack</a>
            @endif
            @if(! $own)<a href="{{ route('candidacy.workspace') }}" class="btn btn-outline btn-md">← Workspace</a>@endif
        </div>
    </x-slot:actions>

    {{-- The stage timeline: one current stage, from the last completed milestone --}}
    @if($viewer !== 'supervisor')
        <ol class="list-none m-0 p-0 grid gap-px bg-acpm-line border border-acpm-line" style="grid-template-columns: repeat({{ max(1, count($timeline)) }}, minmax(0, 1fr))" aria-label="Stages">
            @foreach($timeline as $t)
                <li class="p-3 text-[13px] {{ $t['current'] ? 'bg-acpm-navy text-white' : ($t['done'] ? 'bg-acpm-success-tint' : 'bg-white') }}" @if($t['current']) aria-current="step" @endif title="{{ $t['stage']->description }}">
                    <span class="block font-semibold">{{ $t['done'] && ! $t['current'] ? '✓ ' : '' }}{{ $t['stage']->label() }}</span>
                    <span class="block {{ $t['current'] ? 'text-acpm-on-navy' : 'text-acpm-muted' }}">{{ $t['current'] ? 'Current stage' : ($t['done'] ? 'Done' : 'To come') }}</span>
                </li>
            @endforeach
        </ol>
    @endif

    @if(count($tabs) > 1)
        <nav aria-label="Candidacy" class="flex gap-0 overflow-x-auto border-b border-acpm-line">
            @foreach($tabs as $key => $label)
                <a href="{{ $base }}?tab={{ $key }}" @if($tab === $key) aria-current="page" @endif class="px-4 py-3 text-[15px] font-semibold whitespace-nowrap border-b-2 -mb-px no-underline {{ $tab === $key ? 'border-acpm-gold text-acpm-ink' : 'border-transparent text-acpm-muted hover:text-acpm-ink' }}">{{ $label }}</a>
            @endforeach
        </nav>
    @endif

    @switch($tab)
        @case('overview')
            <div class="grid gap-5 lg:grid-cols-[1.6fr_1fr]">
                <div class="flex flex-col gap-5">
                    <section class="card p-7 {{ $next?->isOverdue() ? 'border-l-4 !border-l-acpm-danger' : 'border-l-4 !border-l-acpm-gold' }}">
                        <p class="eyebrow">Next action</p>
                        @if($next)
                            <p class="m-0 font-heading font-semibold text-[22px]">{{ $next->title }}</p>
                            <p class="m-0 mt-1 text-acpm-muted">With: <strong class="text-acpm-ink">{{ $next->ownerLabel() }}</strong>@if($next->due_on) · due {{ $next->due_on->format('j M Y') }}@if($next->isOverdue()) <span class="text-acpm-danger font-semibold">(overdue)</span>@endif @endif</p>
                            @if($next->due_source)<p class="m-0 text-[13px] text-acpm-muted">Date source: {{ $next->due_source }}</p>@endif
                            @if($next->description)<p class="m-0 mt-2 text-[15px] whitespace-pre-line">{{ $next->description }}</p>@endif
                        @else
                            <p class="m-0 text-acpm-muted">Nothing is waiting right now.</p>
                        @endif
                        @if($candidate->blocker)<div class="alert alert-warn mt-4">{{ $candidate->blocker }}. You can carry on with suitable learning and workplace planning in the meantime.</div>@endif
                        @if($candidate->decision && $candidate->decision->candidate_message && $own)
                            <div class="alert alert-info mt-4"><strong>{{ $candidate->decision->label }}:</strong> {{ $candidate->decision->candidate_message }}@if($candidate->decision_note)<br>{{ $candidate->decision_note }}@endif</div>
                        @endif
                    </section>

                    {{-- Learning, verified practice, logbook and Council status are shown side by side, never merged --}}
                    <div class="grid gap-4 sm:grid-cols-2">
                        <div class="card p-6">
                            <p class="m-0 text-[14px] text-acpm-muted">Competency coverage (verified practice)</p>
                            <p class="m-0 font-heading text-[30px] font-semibold">{{ $cov['assigned'] ? $cov['verified'].' of '.$cov['assigned'] : 'Not yet set' }}</p>
                            @if($cov['assigned'])<span class="progress mt-2"><span style="width: {{ $cov['percent'] }}%"></span></span><p class="m-0 mt-1 text-[13px] text-acpm-muted">{{ $cov['submitted'] }} with practical evidence submitted</p>@endif
                        </div>
                        <div class="card p-6">
                            <p class="m-0 text-[14px] text-acpm-muted">Learning</p>
                            <p class="m-0 font-heading text-[30px] font-semibold">{{ $summary['learning']['done'] }} <span class="text-[18px] text-acpm-muted font-normal">reviewed of {{ $summary['learning']['recorded'] }} recorded</span></p>
                            <p class="m-0 mt-1 text-[13px] text-acpm-muted">{{ $cov['assigned'] ? $cov['learning'].' of '.$cov['assigned'].' competency areas with completed learning' : '' }}</p>
                        </div>
                        <div class="card p-6">
                            <p class="m-0 text-[14px] text-acpm-muted">Practical hours</p>
                            <p class="m-0 font-heading text-[30px] font-semibold">{{ $fmt($summary['hours']['verified']) }} <span class="text-[18px] text-acpm-muted font-normal">verified of {{ $fmt($summary['hours']['recorded']) }}</span></p>
                            <p class="m-0 mt-1 text-[13px] text-acpm-muted">Each activity counted once · {{ $summary['logbook'] }} linked to logbook entries</p>
                        </div>
                        <div class="card p-6">
                            <p class="m-0 text-[14px] text-acpm-muted">Council registration status</p>
                            <p class="m-0 font-heading text-[22px] font-semibold">{{ $candidate->councilStatusLabel() }}</p>
                            <p class="m-0 mt-1 text-[13px] text-acpm-muted">Stream: {{ $candidate->streamLabel() }}@if($candidate->route) · Route: {{ $candidate->route->title }}@endif</p>
                            @if($candidate->outcome)<p class="m-0 mt-1 text-[14px]"><strong>Council outcome:</strong> {{ $candidate->outcome }} ({{ $candidate->outcome_at?->format('j M Y') }})</p>@endif
                        </div>
                    </div>

                    <section class="card p-7">
                        <h3 class="h-app !text-[20px] m-0 mb-3">Development tracks</h3>
                        <div class="overflow-x-auto">
                            <table class="table-acpm min-w-[560px]">
                                <thead><tr><th>Track</th><th>Sessions attended</th><th>Actions done</th><th>Learning reviewed</th></tr></thead>
                                <tbody>
                                    @foreach($summary['tracks'] as $t)
                                        <tr><td><span class="font-semibold">{{ $t['track']->label() }}</span>@if($t['track']->schedule)<span class="block text-[13px] text-acpm-muted">{{ $t['track']->schedule }}</span>@endif</td>
                                            <td>{{ $t['track']->has_sessions ? $t['sessions_attended'].' of '.$t['sessions_assigned'] : '—' }}</td>
                                            <td>{{ $t['actions_done'] }} of {{ $t['actions_done'] + $t['actions_open'] }}</td>
                                            <td>{{ $t['evidence_done'] }} of {{ $t['evidence'] }}</td></tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                    </section>

                    @php $open = $candidate->actions()->open()->with('owner')->orderByRaw('due_on is null')->orderBy('due_on')->get(); @endphp
                    <section class="card p-7">
                        <h3 class="h-app !text-[20px] m-0 mb-3">All open actions</h3>
                        @forelse($open as $a)
                            <div class="flex flex-wrap justify-between gap-2 py-2.5 border-b border-acpm-line last:border-0 text-[15px]">
                                <span>{{ $a->title }}@if($a->blocking) <span class="chip chip-danger ml-1">Blocking</span>@endif</span>
                                <span class="text-acpm-muted text-[14px] {{ $a->isOverdue() ? '!text-acpm-danger font-semibold' : '' }}">{{ $a->ownerLabel() }}@if($a->due_on) · {{ $a->due_on->format('j M Y') }}@endif</span>
                            </div>
                        @empty
                            <p class="m-0 text-acpm-muted">None.</p>
                        @endforelse
                    </section>
                </div>

                <aside class="flex flex-col gap-5">
                    <section class="card p-6 flex flex-col gap-2 text-[15px]">
                        <h3 class="h-app !text-[18px] m-0 mb-1">My case</h3>
                        <p class="m-0"><span class="text-acpm-muted">Stage:</span> {{ $candidate->stage?->title ?? '—' }}</p>
                        <p class="m-0"><span class="text-acpm-muted">Cohort:</span> {{ $candidate->cohort?->name ?? '—' }}</p>
                        <p class="m-0"><span class="text-acpm-muted">Mentor:</span> {{ $candidate->mentor?->name ?? 'Not yet assigned' }}</p>
                        <p class="m-0"><span class="text-acpm-muted">Workplace supervisor:</span> {{ $candidate->supervisor?->name ?? 'Not yet assigned' }}</p>
                        <p class="m-0"><span class="text-acpm-muted">Employer:</span> {{ $candidate->employer ?? '—' }}</p>
                        @if($candidate->next_review_on)<p class="m-0"><span class="text-acpm-muted">Next review:</span> {{ $candidate->next_review_on->format('j M Y') }}</p>@endif
                        @if($candidate->rules_version)<p class="m-0"><span class="text-acpm-muted">Council rules:</span> {{ $candidate->rules_version }}</p>@endif
                    </section>
                    @if($candidate->registration_periods)
                        <section class="card p-6">
                            <h3 class="h-app !text-[18px] m-0 mb-2">Registration periods</h3>
                            <ul class="m-0 p-0 list-none flex flex-col gap-2 text-[14px]">
                                @foreach($candidate->registration_periods as $p)<li><strong>{{ $p['from'] ?? '' }} – {{ $p['to'] ?? 'present' }}</strong><br><span class="text-acpm-muted">{{ $p['treatment'] ?? '' }}{{ ! empty($p['recognition']) ? ' · '.$p['recognition'] : '' }}</span></li>@endforeach
                            </ul>
                        </section>
                    @endif
                    @if($timeline)
                        @php $current = collect($timeline)->firstWhere('current', true); @endphp
                        @if($current)
                            <section class="card p-6">
                                <p class="eyebrow">Current stage</p>
                                <h3 class="h-app !text-[18px] m-0">{{ $current['stage']->title }}</h3>
                                <p class="m-0 mt-2 text-[15px] text-acpm-muted">{{ $current['stage']->description }}</p>
                                @if($current['stage']->records)<p class="m-0 mt-2 text-[13px]"><span class="text-acpm-muted">Records:</span> {{ $current['stage']->records }}</p>@endif
                            </section>
                        @endif
                    @endif
                </aside>
            </div>
            @break

        @case('plan')
            <livewire:candidacy.plan :candidate-id="$candidate->id" />
            @break

        @case('evidence')
            <livewire:candidacy.evidence :candidate-id="$candidate->id" kind="practical" />
            @break

        @case('learning')
            <div class="flex flex-col gap-8">
                <livewire:candidacy.evidence :candidate-id="$candidate->id" kind="learning" />
                <livewire:candidacy.sessions :candidate-id="$candidate->id" />
            </div>
            @break

        @case('mentoring')
            <livewire:candidacy.mentoring :candidate-id="$candidate->id" />
            @break

        @case('forms')
            <section class="card p-7">
                <h3 class="h-app !text-[20px] m-0 mb-1">Forms and records</h3>
                <p class="m-0 mb-4 text-acpm-muted text-[15px]">Each form, when it applies, and where it stands.</p>
                <div class="overflow-x-auto">
                    <table class="table-acpm min-w-[760px]">
                        <thead><tr><th>Form</th><th>When it applies</th><th>Filled in by</th><th>Where it stands</th><th></th></tr></thead>
                        <tbody>
                            @foreach($register as $entry)
                                @php
                                    $latest = $entry->handler === 'form' ? $candidate->submissions()->where('candidacy_form_id', $entry->id)->first() : null;
                                    $tabFor = ['idp' => 'plan', 'practical' => 'evidence', 'learning' => 'learning', 'sessions' => 'learning', 'meetings' => 'mentoring'][$entry->handler] ?? null;
                                @endphp
                                <tr>
                                    <td><span class="font-semibold">{{ $entry->reference }}</span> · {{ $entry->title }}</td>
                                    <td class="text-[14px]">{{ $entry->description }}@if($entry->stage)<span class="block text-acpm-muted">Stage: {{ $entry->stage->label() }}</span>@endif</td>
                                    <td class="text-[14px]">{{ \App\Models\Candidacy\ProgrammeForm::PEOPLE[$entry->filled_by] ?? $entry->filled_by }}</td>
                                    <td class="text-[14px]">
                                        @if($latest)
                                            {{ \App\Models\FormSubmission::STATUSES[$latest->status] ?? 'Received' }} · {{ $latest->created_at->format('j M Y') }}
                                            @if($latest->status === 'returned' && $latest->review_note)<span class="block text-acpm-danger">{{ $latest->review_note }}</span>@endif
                                        @elseif($entry->handler === 'form')
                                            Not yet sent
                                        @else
                                            —
                                        @endif
                                    </td>
                                    <td class="whitespace-nowrap text-[14px]">
                                        @if($entry->handler === 'form' && $entry->form && $own && $candidate->status === 'open' && $entry->filled_by === 'candidate' && ($entry->repeatable || ! $latest || $latest->status === 'returned' || $entry->is_intake))
                                            <a href="{{ route('forms.show', $entry->form->slug) }}" class="link-strong">{{ $latest ? 'Update' : 'Fill in' }} →</a>
                                        @elseif($tabFor)
                                            <a href="{{ $base }}?tab={{ $tabFor }}" class="link-strong">Open →</a>
                                        @endif
                                        @if($entry->template_path)<a href="{{ \Illuminate\Support\Facades\Storage::disk('public')->url($entry->template_path) }}" class="block underline mt-1" download>Template: {{ $entry->template_name ?: 'download' }}</a>@endif
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </section>
            @foreach($candidate->submissions()->with(['form', 'candidacyForm'])->get()->unique('candidacy_form_id') as $s)
                @if($s->form)
                    <details class="card p-7" @if($loop->first) open @endif>
                        <summary class="cursor-pointer font-heading font-semibold text-[18px]">{{ $s->candidacyForm?->label() ?? $s->form->name }} — latest version, {{ $s->created_at->format('j M Y') }}</summary>
                        <div class="mt-4">@include('forms.answers', ['form' => $s->form, 'data' => (array) $s->data, 'files' => (array) $s->files, 'submission' => $s])</div>
                    </details>
                @endif
            @endforeach
            @break

        @case('history')
            @php $events = $candidate->events()->where('visible_to_candidate', true)->with('user')->limit(300)->get(); @endphp
            <section class="card p-7">
                <h3 class="h-app !text-[20px] m-0 mb-4">History</h3>
                <ol class="list-none m-0 p-0 flex flex-col">
                    @forelse($events as $ev)
                        <li class="grid sm:grid-cols-[160px_1fr] gap-x-5 gap-y-1 py-3 border-b border-acpm-line last:border-0">
                            <span class="text-[14px] text-acpm-muted">{{ $ev->created_at?->format('j M Y, H:i') }}</span>
                            <span class="text-[15px]"><strong>{{ $ev->title }}</strong>@if($ev->old_value !== null || $ev->new_value !== null) <span class="text-acpm-muted">from “{{ $ev->old_value ?? 'not set' }}” to “{{ $ev->new_value ?? 'not set' }}”</span>@endif
                                <span class="block text-[13px] text-acpm-muted">{{ $ev->user?->name ?? 'System' }} · {{ $ev->role }}</span>
                                @if($ev->body)<span class="block mt-1 whitespace-pre-line">{{ $ev->body }}</span>@endif</span>
                        </li>
                    @empty
                        <li class="text-acpm-muted">Nothing yet.</li>
                    @endforelse
                </ol>
            </section>
            @break
    @endswitch
</x-layout.account>
