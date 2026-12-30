<div class="flex flex-col gap-6">
    @if(! $idp)
        <div class="card p-8">
            <p class="eyebrow">Form 02</p>
            <h2 class="h-app !text-[24px] m-0">Individual Development Plan</h2>
            <p class="m-0 mt-2 text-acpm-muted">Your development plan opens once ACPM has verified your intake form and released it. You will receive an email when it is ready.</p>
        </div>
    @else
        @php $ratings = \App\Models\CandidateIdp::RATINGS; $statuses = \App\Models\CandidateIdp::STATUSES; @endphp
        <div class="card p-7 flex flex-wrap justify-between items-start gap-4">
            <div>
                <p class="eyebrow">Form 02 · Individual Development Plan and gap assessment</p>
                <h2 class="h-app !text-[24px] m-0">Version {{ $idp->version }} <span class="chip {{ $idp->status === 'agreed' ? 'chip-success' : ($idp->status === 'returned' ? 'chip-danger' : 'chip-muted') }} align-middle ml-2">{{ $statuses[$idp->status] ?? $idp->status }}</span></h2>
                <p class="m-0 mt-1 text-acpm-muted text-[15px]">
                    @if($idp->agreed_at)Agreed {{ $idp->agreed_at->format('j M Y') }} by {{ $idp->agreedBy?->name }}.@endif
                    @if($idp->review_on) Next review {{ $idp->review_on->format('j M Y') }}.@endif
                    @if($idp->status === 'submitted') Waiting for {{ $c->mentor ? $c->mentor->name : 'ACPM' }} to agree it.@endif
                </p>
                @if($idp->status === 'returned' && $idp->mentor_note)<div class="alert alert-error mt-3"><strong>Returned:</strong> {{ $idp->mentor_note }}</div>@endif
            </div>
            <div class="flex flex-wrap gap-2 items-center">
                @if($versions->count() > 1)
                    <select wire:change="load($event.target.value)" class="field !w-auto !min-h-[44px]" aria-label="Version">
                        @foreach($versions as $v)<option value="{{ $v->id }}" @selected($v->id === $idp->id)>Version {{ $v->version }} · {{ $statuses[$v->status] ?? $v->status }}</option>@endforeach
                    </select>
                @endif
                @if($idp->status === 'agreed' && in_array($viewer, ['candidate', 'mentor', 'staff']) && $versions->first()?->id === $idp->id)
                    <button type="button" wire:click="newVersion" wire:confirm="Start a new version of the plan? The agreed version stays on record." class="btn btn-outline btn-sm">Start a new version</button>
                @endif
            </div>
        </div>

        @if(session('plan_saved'))<div class="alert alert-success">{{ session('plan_saved') }}</div>@endif
        @error('plan')<div class="alert alert-error">{{ $message }}</div>@enderror

        {{-- ASCEND: S · Set my direction --}}
        <section class="card p-7 flex flex-col gap-5">
            <div><p class="eyebrow">ASCEND · Set my direction</p><h3 class="h-app !text-[20px] m-0">Where do I want to go?</h3></div>
            <div class="grid sm:grid-cols-2 gap-5">
                @foreach(['aspirations' => 'Registration and career aspirations', 'goals' => 'SMART goals and priorities', 'rotation' => 'Placement, rotation or sector moves', 'support_needed' => 'Support needed'] as $k => $label)
                    <div>
                        <label class="field-label" for="plan_{{ $k }}">{{ $label }}</label>
                        <textarea id="plan_{{ $k }}" wire:model.blur="plan.{{ $k }}" rows="4" class="field" @disabled(! $canEdit && ! $canRate)></textarea>
                    </div>
                @endforeach
                <div>
                    <label class="field-label" for="plan_review">Next review date</label>
                    <input id="plan_review" type="date" wire:model.blur="plan.review_on" class="field" @disabled(! $canEdit && ! $canRate)>
                </div>
            </div>
        </section>

        {{-- ASCEND: A · Assess my starting point --}}
        <section class="card p-7 flex flex-col gap-4">
            <div>
                <p class="eyebrow">ASCEND · Assess my starting point</p>
                <h3 class="h-app !text-[20px] m-0">Baseline self-assessment</h3>
                <p class="m-0 mt-1 text-acpm-muted text-[15px]">Rate yourself on each competency area that applies to you, and note the gap. Your mentor adds their rating.</p>
            </div>
            <div class="overflow-x-auto">
                <table class="table-acpm min-w-[860px]">
                    <thead><tr><th class="w-[30%]">Competency area</th><th>Applies</th><th>My rating</th><th>Mentor rating</th><th>Gap and how to close it</th></tr></thead>
                    <tbody>
                        @forelse($competencies as $comp)
                            <tr wire:key="comp_{{ $comp->id }}">
                                <td>
                                    <span class="font-semibold">{{ $comp->label() }}</span>
                                    @if($act = $comp->activitiesFor($c->stream))<details class="mt-1 text-[13px] text-acpm-muted"><summary class="cursor-pointer">Activities</summary><p class="m-0 mt-1 whitespace-pre-line">{{ $act }}</p></details>@endif
                                </td>
                                <td><input type="checkbox" wire:model="baseline.{{ $comp->id }}.applicable" class="check" @disabled(! $canEdit && ! $canRate) aria-label="Applies"></td>
                                <td>
                                    <select wire:model="baseline.{{ $comp->id }}.self" class="field !min-h-[40px] !text-[14px]" @disabled(! $canEdit) aria-label="My rating">
                                        <option value="">—</option>@foreach($ratings as $rk => $rl)<option value="{{ $rk }}">{{ $rl }}</option>@endforeach
                                    </select>
                                </td>
                                <td>
                                    <select wire:model="baseline.{{ $comp->id }}.mentor" class="field !min-h-[40px] !text-[14px]" @disabled(! $canRate) aria-label="Mentor rating">
                                        <option value="">—</option>@foreach($ratings as $rk => $rl)<option value="{{ $rk }}">{{ $rl }}</option>@endforeach
                                    </select>
                                </td>
                                <td><textarea wire:model="baseline.{{ $comp->id }}.gap" rows="2" class="field !text-[14px]" @disabled(! $canEdit && ! $canRate) aria-label="Gap"></textarea></td>
                            </tr>
                        @empty
                            <tr><td colspan="5" class="text-acpm-muted">ACPM has not set up the competency areas yet.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </section>

        @if($canEdit || $canRate)
            <div class="flex flex-wrap gap-3 items-center">
                <button type="button" wire:click="save" class="btn btn-outline">Save</button>
                @if($canEdit)
                    <button type="button" wire:click="submit" wire:confirm="Submit your plan to {{ $c->mentor?->name ?? 'ACPM' }} for agreement? You cannot change it while it is being reviewed." class="btn btn-primary">Submit for agreement</button>
                @endif
            </div>
        @endif

        @if(in_array($viewer, ['mentor', 'staff']) && $idp->status === 'submitted')
            <section class="card p-7 flex flex-col gap-4 border-l-4 !border-l-acpm-gold">
                <h3 class="h-app !text-[20px] m-0">Your decision on this plan</h3>
                <div class="grid sm:grid-cols-2 gap-5">
                    <div><label class="field-label" for="review_on">Next review date</label><input id="review_on" type="date" wire:model="reviewOn" class="field">@error('reviewOn')<p class="field-error">{{ $message }}</p>@enderror</div>
                    <div class="sm:col-span-2"><label class="field-label" for="decision_note">Comments (required when returning)</label><textarea id="decision_note" wire:model="decisionNote" rows="3" class="field"></textarea>@error('decisionNote')<p class="field-error">{{ $message }}</p>@enderror</div>
                </div>
                <div class="flex flex-wrap gap-3">
                    <button type="button" wire:click="agree" class="btn btn-primary">Agree the plan</button>
                    <button type="button" wire:click="returnPlan" class="btn btn-outline">Return with comments</button>
                </div>
            </section>
        @endif

        {{-- ASCEND: E · Engage and apply — the action tracker --}}
        <section class="card p-7 flex flex-col gap-4">
            <div>
                <p class="eyebrow">ASCEND · Engage and apply</p>
                <h3 class="h-app !text-[20px] m-0">Action tracker</h3>
                <p class="m-0 mt-1 text-acpm-muted text-[15px]">Learning, workplace and mentoring actions that close your gaps. Actions nobody owns yet show as "not yet assigned".</p>
            </div>
            <div class="overflow-x-auto">
                <table class="table-acpm min-w-[860px]">
                    <thead><tr><th>Action</th><th>Type</th><th>Competency / module</th><th>Owner</th><th>Due</th><th>Status</th><th></th></tr></thead>
                    <tbody>
                        @forelse($actions as $a)
                            <tr wire:key="act_{{ $a->id }}" class="{{ $a->status === 'done' ? 'opacity-60' : '' }}">
                                <td><span class="font-semibold">{{ $a->title }}</span>@if($a->blocking)<span class="chip chip-danger ml-2">Blocking</span>@endif @if($a->description)<p class="m-0 text-[13px] text-acpm-muted">{{ \Illuminate\Support\Str::limit($a->description, 160) }}</p>@endif</td>
                                <td class="text-[14px]">{{ \App\Models\CandidateAction::KINDS[$a->kind] ?? $a->kind }}</td>
                                <td class="text-[14px]">{{ $a->competency?->label() ?? $a->module?->label() ?? $a->track?->label() ?? '—' }}</td>
                                <td class="text-[14px]">{{ $a->ownerLabel() }}</td>
                                <td class="text-[14px] whitespace-nowrap {{ $a->isOverdue() ? 'text-acpm-danger font-semibold' : '' }}">{{ $a->due_on?->format('j M Y') ?? '—' }}@if($a->isOverdue()) · overdue @endif @if($a->due_source)<span class="block text-[12px] text-acpm-muted font-normal">{{ $a->due_source }}</span>@endif</td>
                                <td class="text-[14px]">{{ $a->status === 'done' ? 'Done '.$a->done_at?->format('j M') : 'Open' }}</td>
                                <td class="whitespace-nowrap text-[14px]">
                                    @if(! $a->system_key && ($viewer === 'mentor' || $viewer === 'staff' || ($viewer === 'candidate' && $a->owner_role === 'candidate')))
                                        <button type="button" wire:click="toggleDone({{ $a->id }})" class="underline">{{ $a->status === 'done' ? 'Reopen' : 'Mark done' }}</button>
                                    @endif
                                    @if(! $a->system_key && ($canEdit || in_array($viewer, ['mentor', 'staff'])))
                                        · <button type="button" wire:click="editAction({{ $a->id }})" class="underline">Edit</button>
                                        · <button type="button" wire:click="removeAction({{ $a->id }})" wire:confirm="Cancel this action?" class="underline text-acpm-muted">Cancel</button>
                                    @endif
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="7" class="text-acpm-muted">No actions yet.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            @if($canEdit || in_array($viewer, ['mentor', 'staff']))
                <form wire:submit="saveAction" class="border border-acpm-line bg-acpm-surface p-5 grid sm:grid-cols-3 gap-4">
                    <p class="sm:col-span-3 m-0 font-semibold">{{ $editingAction ? 'Edit action' : 'Add an action' }}</p>
                    <div class="sm:col-span-2"><label class="field-label" for="a_title">Action</label><input id="a_title" wire:model="action.title" class="field">@error('action.title')<p class="field-error">{{ $message }}</p>@enderror</div>
                    <div><label class="field-label" for="a_kind">Type</label><select id="a_kind" wire:model="action.kind" class="field">@foreach(\App\Models\CandidateAction::KINDS as $k => $l)<option value="{{ $k }}">{{ $l }}</option>@endforeach</select></div>
                    <div><label class="field-label" for="a_comp">Competency area</label><select id="a_comp" wire:model="action.competency_id" class="field"><option value="">—</option>@foreach($competencies as $comp)<option value="{{ $comp->id }}">{{ $comp->label() }}</option>@endforeach</select></div>
                    <div><label class="field-label" for="a_mod">Learning module</label><select id="a_mod" wire:model="action.module_id" class="field"><option value="">—</option>@foreach($modules as $m)<option value="{{ $m->id }}">{{ $m->label() }}</option>@endforeach</select></div>
                    <div><label class="field-label" for="a_track">Track</label><select id="a_track" wire:model="action.track_id" class="field"><option value="">—</option>@foreach($tracks as $t)<option value="{{ $t->id }}">{{ $t->label() }}</option>@endforeach</select></div>
                    <div><label class="field-label" for="a_stage">Stage of work</label><input id="a_stage" wire:model="action.stage_of_work" class="field"></div>
                    <div><label class="field-label" for="a_owner">Owner</label><select id="a_owner" wire:model="action.owner_role" class="field">@foreach(\App\Models\CandidateAction::OWNERS as $k => $l)<option value="{{ $k }}">{{ $l }}</option>@endforeach</select></div>
                    <div><label class="field-label" for="a_due">Due date</label><input id="a_due" type="date" wire:model="action.due_on" class="field"></div>
                    <div class="sm:col-span-2"><label class="field-label" for="a_src">Where the due date comes from</label><input id="a_src" wire:model="action.due_source" class="field" placeholder="e.g. Programme date, or the Council deadline in their letter of 3 March"></div>
                    <div class="flex items-end"><label class="flex items-center gap-2 text-[15px]"><input type="checkbox" wire:model="action.blocking" class="check"> Blocks progress</label></div>
                    <div class="sm:col-span-3"><label class="field-label" for="a_desc">Details and evidence expected</label><textarea id="a_desc" wire:model="action.description" rows="2" class="field"></textarea></div>
                    <div class="sm:col-span-3 flex gap-3"><button class="btn btn-primary btn-sm">{{ $editingAction ? 'Save action' : 'Add action' }}</button>@if($editingAction)<button type="button" wire:click="resetAction" class="btn btn-outline btn-sm">Cancel</button>@endif</div>
                </form>
            @endif
        </section>

        @if($reviews->isNotEmpty())
            <section class="card p-7">
                <h3 class="h-app !text-[18px] m-0 mb-3">Plan decisions</h3>
                <ul class="m-0 p-0 list-none flex flex-col gap-2 text-[15px]">
                    @foreach($reviews as $r)<li>{{ $r->decided_on->format('j M Y') }} · version {{ $r->revision }} · <strong>{{ \App\Models\CandidateReview::DECISIONS[$r->decision] ?? $r->decision }}</strong> by {{ $r->reviewer?->name }} ({{ $r->role }})@if($r->reasons) — {{ $r->reasons }}@endif</li>@endforeach
                </ul>
            </section>
        @endif
    @endif
</div>
