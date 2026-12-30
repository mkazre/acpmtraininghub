@php
    $canWrite = in_array($viewer, ['candidate', 'mentor', 'staff']) && $c->status === 'open';
    $confirmedC = ! empty($agreement['candidate_confirmed_at']);
    $confirmedM = ! empty($agreement['mentor_confirmed_at']);
@endphp
<div class="flex flex-col gap-6">
    @if(session('mentoring_saved'))<div class="alert alert-success">{{ session('mentoring_saved') }}</div>@endif

    <div class="card p-6 bg-acpm-navy text-white !border-acpm-navy">
        <p class="m-0 text-acpm-gold-light text-[13px] font-semibold tracking-wide uppercase">Mentee value proposition</p>
        <p class="m-0 mt-1 font-heading text-[20px] font-semibold">Be intentional. Be coachable. Turn guidance into action and evidence.</p>
        <p class="m-0 mt-2 text-acpm-on-navy text-[14px]">Prepare → Participate → Practise → Reflect → Repeat · Progress is demonstrated through evidence, not attendance.</p>
    </div>

    {{-- C · Connect and contract --}}
    <section class="card p-7 flex flex-col gap-4">
        <div class="flex flex-wrap justify-between gap-3">
            <div>
                <p class="eyebrow">ASCEND · Connect and contract</p>
                <h3 class="h-app !text-[20px] m-0">Mentoring agreement</h3>
                <p class="m-0 mt-1 text-acpm-muted text-[15px]">Mentor: <strong class="text-acpm-ink">{{ $c->mentor?->name ?? 'not yet assigned' }}</strong>. Agree roles, boundaries and your meeting rhythm, then both confirm.</p>
            </div>
            <div class="text-[14px] text-right">
                <p class="m-0">{!! $confirmedC ? '<span class="chip chip-success">Candidate confirmed</span>' : '<span class="chip chip-muted">Candidate not confirmed</span>' !!}</p>
                <p class="m-0 mt-1">{!! $confirmedM ? '<span class="chip chip-success">Mentor confirmed</span>' : '<span class="chip chip-muted">Mentor not confirmed</span>' !!}</p>
            </div>
        </div>
        <div class="grid sm:grid-cols-2 gap-4">
            @foreach(['goals' => 'What we want to achieve', 'roles' => 'Roles and responsibilities', 'boundaries' => 'Professional boundaries and limits', 'confidentiality' => 'Confidentiality and how we raise concerns'] as $k => $label)
                <div><label class="field-label" for="ag_{{ $k }}">{{ $label }}</label><textarea id="ag_{{ $k }}" wire:model="agreement.{{ $k }}" rows="3" class="field" @disabled(! $canWrite)></textarea></div>
            @endforeach
            <div><label class="field-label" for="ag_rhythm">Meeting rhythm</label><input id="ag_rhythm" wire:model="agreement.rhythm" class="field" placeholder="e.g. every second Thursday, 45 minutes, online" @disabled(! $canWrite)></div>
        </div>
        @if($canWrite)
            <div class="flex flex-wrap gap-3">
                <button type="button" wire:click="saveAgreement" class="btn btn-outline btn-sm">Save</button>
                @if(in_array($viewer, ['candidate', 'mentor']) && ! ($viewer === 'candidate' ? $confirmedC : $confirmedM))
                    <button type="button" wire:click="confirmAgreement" class="btn btn-primary btn-sm">I confirm this agreement</button>
                @endif
            </div>
            <p class="m-0 text-[13px] text-acpm-muted">Changing the wording asks both of you to confirm again.</p>
        @endif
    </section>

    {{-- Build my support network --}}
    <section class="card p-7 flex flex-col gap-4">
        <div>
            <p class="eyebrow">Build my support network</p>
            <h3 class="h-app !text-[20px] m-0">Mentor map</h3>
            <p class="m-0 mt-1 text-acpm-muted text-[15px]">Registered mentor and supervisor, specialist advisers, peers and role models, employer, placement partner and trainer.</p>
        </div>
        @foreach($network as $i => $row)
            <div class="grid sm:grid-cols-[1fr_1fr_1.5fr_auto] gap-3 items-start" wire:key="net_{{ $i }}">
                <input wire:model="network.{{ $i }}.name" class="field" placeholder="Name" aria-label="Name" @disabled(! $canWrite)>
                <input wire:model="network.{{ $i }}.relationship" class="field" placeholder="Relationship, e.g. specialist adviser" aria-label="Relationship" @disabled(! $canWrite)>
                <input wire:model="network.{{ $i }}.help" class="field" placeholder="How they help me progress" aria-label="How they help" @disabled(! $canWrite)>
                @if($canWrite)<button type="button" wire:click="removeContact({{ $i }})" class="text-[14px] underline text-acpm-muted mt-3">Remove</button>@endif
            </div>
        @endforeach
        @if($canWrite)<div class="flex gap-3"><button type="button" wire:click="addContact" class="btn btn-outline btn-sm">+ Add a person</button><button type="button" wire:click="saveNetwork" class="btn btn-primary btn-sm">Save mentor map</button></div>@endif
    </section>

    {{-- Make every mentorship session count --}}
    <section class="card p-7 flex flex-col gap-4">
        <div>
            <p class="eyebrow">Make every mentorship session count</p>
            <h3 class="h-app !text-[20px] m-0">Mentoring meetings</h3>
            <p class="m-0 mt-1 text-acpm-muted text-[15px]"><strong>Before:</strong> review goals, send the agenda, bring questions. <strong>During:</strong> listen actively, discuss evidence, agree next actions. <strong>After:</strong> act on feedback, record learning, report progress.</p>
        </div>
        @foreach($meetings as $m)
            <article class="border border-acpm-line p-5 flex flex-col gap-2" wire:key="mt_{{ $m->id }}">
                <div class="flex flex-wrap justify-between gap-2">
                    <p class="m-0 font-semibold">{{ $m->scheduled_at?->format('l j F Y, H:i') }}</p>
                    <span class="chip {{ $m->status === 'held' ? 'chip-success' : ($m->status === 'cancelled' ? 'chip-muted' : 'chip-warn') }}">{{ \App\Models\CandidateMeeting::STATUSES[$m->status] }}</span>
                </div>
                @foreach(['agenda' => 'Agenda', 'discussion' => 'Discussion', 'agreed_actions' => 'Agreed actions', 'candidate_reflection' => 'Candidate reflection', 'mentor_notes' => 'Mentor notes'] as $k => $label)
                    @if($m->{$k})<p class="m-0 text-[15px] whitespace-pre-line"><span class="text-acpm-muted text-[13px] block">{{ $label }}</span>{{ $m->{$k} }}</p>@endif
                @endforeach
                @if($canWrite)
                    <div class="flex gap-4 text-[14px]">
                        <button type="button" wire:click="editMeeting({{ $m->id }})" class="underline">Update</button>
                        @if($m->agreed_actions)<button type="button" wire:click="actionsToTracker({{ $m->id }})" class="underline">Add agreed actions to my action tracker</button>@endif
                    </div>
                @endif
            </article>
        @endforeach
        @if($canWrite)
            <form wire:submit="saveMeeting" class="border border-acpm-line bg-acpm-surface p-5 grid sm:grid-cols-2 gap-4">
                <p class="sm:col-span-2 m-0 font-semibold">{{ $meetingId ? 'Update meeting' : 'Plan a meeting' }}</p>
                <div><label class="field-label" for="m_at">Date and time</label><input id="m_at" type="datetime-local" wire:model="meeting.scheduled_at" class="field">@error('meeting.scheduled_at')<p class="field-error">{{ $message }}</p>@enderror</div>
                <div><label class="field-label" for="m_st">Status</label><select id="m_st" wire:model="meeting.status" class="field">@foreach(\App\Models\CandidateMeeting::STATUSES as $k => $l)<option value="{{ $k }}">{{ $l }}</option>@endforeach</select></div>
                <div class="sm:col-span-2"><label class="field-label" for="m_ag">Agenda and questions</label><textarea id="m_ag" wire:model="meeting.agenda" rows="3" class="field"></textarea></div>
                <div class="sm:col-span-2"><label class="field-label" for="m_di">Discussion</label><textarea id="m_di" wire:model="meeting.discussion" rows="3" class="field"></textarea></div>
                <div class="sm:col-span-2"><label class="field-label" for="m_ac">Agreed actions (one per line)</label><textarea id="m_ac" wire:model="meeting.agreed_actions" rows="3" class="field"></textarea></div>
                @if($viewer === 'candidate')
                    <div class="sm:col-span-2"><label class="field-label" for="m_re">My reflection afterwards</label><textarea id="m_re" wire:model="meeting.candidate_reflection" rows="3" class="field"></textarea></div>
                @else
                    <div class="sm:col-span-2"><label class="field-label" for="m_no">Mentor notes</label><textarea id="m_no" wire:model="meeting.mentor_notes" rows="3" class="field"></textarea></div>
                @endif
                <div class="sm:col-span-2 flex gap-3"><button class="btn btn-primary btn-sm">Save meeting</button>@if($meetingId)<button type="button" wire:click="resetMeeting" class="btn btn-outline btn-sm">Cancel</button>@endif</div>
            </form>
        @endif
    </section>

    {{-- N · Navigate feedback and challenges --}}
    <section class="card p-7 flex flex-col gap-4">
        <div>
            <p class="eyebrow">ASCEND · Navigate feedback and challenges</p>
            <h3 class="h-app !text-[20px] m-0">Reflective journal</h3>
            <p class="m-0 mt-1 text-acpm-muted text-[15px]">Record what happened, what you learned and what you will do next. For a setback, conflict or unmet expectation, write your corrective action plan.@if($viewer !== 'candidate') You see the entries the candidate shared.@endif</p>
        </div>
        @forelse($journal as $j)
            <article class="border border-acpm-line p-5" wire:key="jr_{{ $j->id }}">
                <div class="flex flex-wrap justify-between gap-2">
                    <p class="m-0 font-semibold">{{ $j->title }} <span class="text-acpm-muted font-normal text-[14px]">· {{ $j->entry_on->format('j M Y') }} · {{ \App\Models\CandidateJournalEntry::KINDS[$j->kind] }}</span></p>
                    @if($viewer === 'candidate')<span class="text-[13px] text-acpm-muted">{{ $j->shared ? 'Shared with my mentor' : 'Private' }} · <button type="button" wire:click="editEntry({{ $j->id }})" class="underline">Edit</button></span>@endif
                </div>
                @foreach(['experience' => 'What happened', 'learning' => 'What I learned', 'next_steps' => $j->kind === 'challenge' ? 'Corrective action plan' : 'Next steps'] as $k => $label)
                    @if($j->{$k})<p class="m-0 mt-2 text-[15px] whitespace-pre-line"><span class="text-acpm-muted text-[13px] block">{{ $label }}</span>{{ $j->{$k} }}</p>@endif
                @endforeach
                @if($j->action)<p class="m-0 mt-2 text-[13px] text-acpm-muted">Linked action: {{ $j->action->title }}</p>@endif
            </article>
        @empty
            <p class="m-0 text-acpm-muted">No entries yet.</p>
        @endforelse
        @if($viewer === 'candidate' && $c->status === 'open')
            <form wire:submit="saveEntry" class="border border-acpm-line bg-acpm-surface p-5 grid sm:grid-cols-2 gap-4">
                <p class="sm:col-span-2 m-0 font-semibold">{{ $entryId ? 'Edit entry' : 'New entry' }}</p>
                <div><label class="field-label" for="j_title">Title</label><input id="j_title" wire:model="entry.title" class="field">@error('entry.title')<p class="field-error">{{ $message }}</p>@enderror</div>
                <div class="grid grid-cols-2 gap-3">
                    <div><label class="field-label" for="j_on">Date</label><input id="j_on" type="date" wire:model="entry.entry_on" class="field"></div>
                    <div><label class="field-label" for="j_kind">Type</label><select id="j_kind" wire:model.live="entry.kind" class="field">@foreach(\App\Models\CandidateJournalEntry::KINDS as $k => $l)<option value="{{ $k }}">{{ $l }}</option>@endforeach</select></div>
                </div>
                <div class="sm:col-span-2"><label class="field-label" for="j_exp">What happened</label><textarea id="j_exp" wire:model="entry.experience" rows="3" class="field"></textarea></div>
                <div class="sm:col-span-2"><label class="field-label" for="j_learn">What I learned</label><textarea id="j_learn" wire:model="entry.learning" rows="3" class="field"></textarea></div>
                <div class="sm:col-span-2"><label class="field-label" for="j_next">{{ ($entry['kind'] ?? '') === 'challenge' ? 'Corrective action plan' : 'Next steps' }}</label><textarea id="j_next" wire:model="entry.next_steps" rows="3" class="field"></textarea></div>
                <div><label class="field-label" for="j_act">Linked action</label><select id="j_act" wire:model="entry.action_id" class="field"><option value="">—</option>@foreach($actions as $a)<option value="{{ $a->id }}">{{ $a->title }}</option>@endforeach</select></div>
                <div class="flex items-end"><label class="flex items-center gap-2 text-[15px]"><input type="checkbox" wire:model="entry.shared" class="check"> Share with my mentor</label></div>
                <div class="sm:col-span-2 flex gap-3"><button class="btn btn-primary btn-sm">Save entry</button>@if($entryId)<button type="button" wire:click="resetEntry" class="btn btn-outline btn-sm">Cancel</button>@endif</div>
            </form>
        @endif
    </section>
</div>
