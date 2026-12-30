@php
    $practical = $kind === 'practical';
    $statuses = \App\Models\CandidateEvidence::STATUSES;
    $chip = fn ($s) => match ($s) { 'accepted', 'mentor_reviewed' => 'chip-success', 'supervisor_verified' => 'chip-gold', 'returned' => 'chip-danger', 'submitted' => 'chip-warn', default => 'chip-muted' };
    $compNames = $competencies->keyBy('id');
    $fileUrl = fn ($e, $id) => route('candidacy.file', ['evidence', $e->id, $id]);
    $service = app(\App\Services\Candidacy\CandidacyService::class);
@endphp
<div class="flex flex-col gap-5">
    <div class="flex flex-wrap justify-between items-end gap-3">
        <div>
            <p class="eyebrow">{{ $practical ? 'Form 03 · Practical experience and logbook evidence' : 'Form 04 and tracks · Learning record' }}</p>
            <p class="m-0 text-acpm-muted text-[15px] max-w-[720px]">
                @if($practical)
                    Record your practical work continuously: the project, your role, what you personally did, the decision or outcome, hours and the person who supervised it. Your supervisor verifies it, then your mentor reviews it.
                @else
                    Record your learning: Form 04 modules, assigned courses and track sessions. Keep course completion and applying it on a project separate: describe where you applied it.
                @endif
            </p>
        </div>
        <div class="flex gap-2 items-center">
            <select wire:model.live="statusFilter" class="field !w-auto !min-h-[44px]" aria-label="Show">
                <option value="">All items</option>@foreach($statuses as $k => $l)<option value="{{ $k }}">{{ $l }}</option>@endforeach
            </select>
            @if($viewer === 'candidate' && $c->status === 'open' && ! $showForm)
                <button type="button" wire:click="create" class="btn btn-primary btn-sm">+ Add {{ $practical ? 'practical evidence' : 'a learning record' }}</button>
            @endif
        </div>
    </div>

    @if(session('evidence_saved'))<div class="alert alert-success">{{ session('evidence_saved') }}</div>@endif
    @error('item')<div class="alert alert-error">{{ $message }}</div>@enderror

    @if($showForm)
        <form wire:submit="submit" class="card p-7 grid sm:grid-cols-2 gap-x-5 gap-y-4" novalidate>
            <h3 class="sm:col-span-2 h-app !text-[20px] m-0">{{ $editing ? 'Edit' : 'New' }} {{ $practical ? 'practical evidence' : 'learning record' }}</h3>
            <div class="sm:col-span-2"><label class="field-label" for="ev_title">Title <span class="text-acpm-danger">*</span></label><input id="ev_title" wire:model="item.title" class="field" placeholder="{{ $practical ? 'e.g. Tender evaluation for the clinic upgrade' : 'e.g. Contract Management module' }}">@error('item.title')<p class="field-error">{{ $message }}</p>@enderror</div>

            @if($practical)
                <div><label class="field-label" for="ev_project">Project <span class="text-acpm-danger">*</span></label><input id="ev_project" wire:model="item.project" class="field">@error('item.project')<p class="field-error">{{ $message }}</p>@enderror</div>
                <div><label class="field-label" for="ev_employer">Employer or host</label><input id="ev_employer" wire:model="item.employer" class="field"></div>
                <div><label class="field-label" for="ev_role">Your role <span class="text-acpm-danger">*</span></label><input id="ev_role" wire:model="item.role" class="field">@error('item.role')<p class="field-error">{{ $message }}</p>@enderror</div>
                <div><label class="field-label" for="ev_stage">Stage of work</label><input id="ev_stage" wire:model="item.stage_of_work" class="field"></div>
            @else
                <div><label class="field-label" for="ev_module">Learning module (Form 04)</label><select id="ev_module" wire:model="item.module_id" class="field"><option value="">—</option>@foreach($modules as $m)<option value="{{ $m->id }}">{{ $m->label() }}{{ $m->track ? ' · '.$m->track->label() : '' }}</option>@endforeach</select></div>
                <div><label class="field-label" for="ev_session">Track session</label><select id="ev_session" wire:model="item.session_id" class="field"><option value="">—</option>@foreach($sessions as $s)<option value="{{ $s->id }}">{{ $s->starts_at?->format('j M Y') }} · {{ $s->title }}</option>@endforeach</select></div>
                <div class="sm:col-span-2"><label class="field-label" for="ev_course">Programme on the Training Hub</label><select id="ev_course" wire:model="item.course_id" class="field"><option value="">—</option>@foreach($courses as $co)<option value="{{ $co->id }}">{{ $co->title }}</option>@endforeach</select></div>
            @endif

            <div><label class="field-label" for="ev_from">{{ $practical ? 'From' : 'Date' }} @if($practical)<span class="text-acpm-danger">*</span>@endif</label><input id="ev_from" type="date" wire:model="item.from_on" class="field">@error('item.from_on')<p class="field-error">{{ $message }}</p>@enderror</div>
            <div><label class="field-label" for="ev_to">To</label><input id="ev_to" type="date" wire:model="item.to_on" class="field">@error('item.to_on')<p class="field-error">{{ $message }}</p>@enderror</div>

            <div class="sm:col-span-2"><label class="field-label" for="ev_contrib">{{ $practical ? 'What you personally did' : 'What you learned' }} <span class="text-acpm-danger">*</span></label><textarea id="ev_contrib" wire:model="item.contribution" rows="5" class="field"></textarea>@error('item.contribution')<p class="field-error">{{ $message }}</p>@enderror</div>
            <div class="sm:col-span-2"><label class="field-label" for="ev_outcome">{{ $practical ? 'The decision or outcome' : 'Where you applied it on a project (if you have)' }}</label><textarea id="ev_outcome" wire:model="item.outcome" rows="3" class="field"></textarea></div>

            @if($practical)
                <div><label class="field-label" for="ev_hours">Hours</label><input id="ev_hours" type="number" step="0.5" min="0" wire:model="item.hours" class="field"><p class="m-0 mt-1 text-[13px] text-acpm-muted">Counted once for this activity, however many competency areas it supports.</p></div>
                <div><label class="field-label" for="ev_period">Registration period</label><select id="ev_period" wire:model="item.registration_period" class="field"><option value="">—</option>@foreach($periods as $p)<option>{{ $p }}</option>@endforeach</select></div>
                <div><label class="field-label" for="ev_logbook">Logbook entry reference</label><input id="ev_logbook" wire:model="item.logbook_ref" class="field" placeholder="The entry in your SACPCMP logbook"></div>
                <div></div>
                <div><label class="field-label" for="ev_sup">Supervisor who verifies this <span class="text-acpm-danger">*</span></label><input id="ev_sup" wire:model="item.supervisor_name" class="field">@error('item.supervisor_name')<p class="field-error">{{ $message }}</p>@enderror</div>
                <div><label class="field-label" for="ev_supmail">Supervisor's email <span class="text-acpm-danger">*</span></label><input id="ev_supmail" type="email" wire:model="item.supervisor_email" class="field">@error('item.supervisor_email')<p class="field-error">{{ $message }}</p>@enderror<p class="m-0 mt-1 text-[13px] text-acpm-muted">They receive an email to verify it when you submit.</p></div>
            @endif

            <fieldset class="sm:col-span-2">
                <legend class="field-label">Competency areas this supports</legend>
                <div class="grid sm:grid-cols-2 gap-2 mt-1">
                    @forelse($competencies as $comp)<label class="flex items-start gap-2 text-[14px]"><input type="checkbox" wire:model="item.competency_ids" value="{{ $comp->id }}" class="check mt-0.5"> {{ $comp->label() }}</label>@empty<span class="text-acpm-muted text-[14px]">Not set up yet.</span>@endforelse
                </div>
            </fieldset>
            @if($actions->isNotEmpty())
                <fieldset class="sm:col-span-2">
                    <legend class="field-label">Development plan actions it closes</legend>
                    <div class="grid sm:grid-cols-2 gap-2 mt-1">@foreach($actions as $a)<label class="flex items-start gap-2 text-[14px]"><input type="checkbox" wire:model="item.action_ids" value="{{ $a->id }}" class="check mt-0.5"> {{ $a->title }}</label>@endforeach</div>
                </fieldset>
            @endif

            <div class="sm:col-span-2">
                <p class="field-label">Supporting files</p>
                <p class="m-0 mb-2 text-[13px] text-acpm-muted">For example a redacted project brief, programme, site inspection record, tender review, meeting record or certificate. Only share what you are permitted to share. Say briefly what each file demonstrates.</p>
                @foreach($files as $fid => $f)
                    <div class="grid sm:grid-cols-[1fr_1.4fr_auto] gap-3 items-center border border-acpm-line bg-acpm-surface px-4 py-2 mb-2" wire:key="evf_{{ $fid }}">
                        <span class="truncate text-[14px]">{{ $f['name'] }}</span>
                        <input wire:model="fileNotes.{{ $fid }}" class="field !min-h-[40px] !text-[14px]" placeholder="What this file demonstrates" aria-label="What this file demonstrates">
                        <button type="button" wire:click="removeFile('{{ $fid }}')" class="text-[14px] underline text-acpm-muted">Remove</button>
                    </div>
                @endforeach
                <label class="flex flex-col items-center gap-1 border border-dashed border-acpm-line bg-white px-5 py-5 text-center cursor-pointer hover:border-acpm-navy" x-data="{ busy: false }" x-on:livewire-upload-start="busy = true" x-on:livewire-upload-finish="busy = false" x-on:livewire-upload-error="busy = false">
                    <span class="font-semibold text-[15px]" x-text="busy ? 'Uploading…' : 'Add files'"></span>
                    <span class="text-[13px] text-acpm-muted">PDF, Word, Excel, PowerPoint, images or ZIP · up to 25 MB each</span>
                    <input type="file" wire:model="upload" multiple class="sr-only">
                </label>
                @error('upload')<p class="field-error">{{ $message }}</p>@enderror
            </div>

            <div class="sm:col-span-2 flex flex-wrap gap-3 pt-2">
                <button type="button" wire:click="saveDraft" class="btn btn-outline">Save draft</button>
                <button type="submit" class="btn btn-primary" wire:confirm="Submit this for review? It is locked while it is being reviewed.">Submit for review</button>
                <button type="button" wire:click="cancel" class="btn btn-outline">Close</button>
            </div>
        </form>
    @endif

    @forelse($items as $e)
        <article class="card p-6 flex flex-col gap-3" wire:key="ev_{{ $e->id }}">
            <div class="flex flex-wrap justify-between gap-3 items-start">
                <div>
                    <h3 class="m-0 font-heading font-semibold text-[18px]">{{ $e->title }}</h3>
                    <p class="m-0 text-[14px] text-acpm-muted">
                        {{ collect([$e->project, $e->employer, $e->module?->label(), $e->session?->title, $e->course?->title])->filter()->implode(' · ') }}
                        @if($e->from_on) · {{ $e->from_on->format('j M Y') }}{{ $e->to_on ? ' – '.$e->to_on->format('j M Y') : '' }}@endif
                        @if($practical && $e->hours) · {{ rtrim(rtrim(number_format($e->hours, 2), '0'), '.') }} hours @endif
                    </p>
                </div>
                <div class="text-right">
                    <span class="chip {{ $chip($e->status) }}">{{ $statuses[$e->status] ?? $e->status }}</span>
                    <p class="m-0 mt-1 text-[13px] text-acpm-muted">Revision {{ $e->revision }} · with: {{ $e->holder() }}</p>
                </div>
            </div>
            @if($e->competency_ids)<p class="m-0 text-[14px]"><span class="text-acpm-muted">Competency areas:</span> {{ collect($e->competency_ids)->map(fn ($id) => $compNames[$id]?->label())->filter()->implode('; ') }}</p>@endif
            <details class="text-[15px]">
                <summary class="cursor-pointer font-semibold text-[14px]">Details, files and decisions</summary>
                <div class="mt-3 flex flex-col gap-3">
                    @if($e->role)<p class="m-0"><span class="text-acpm-muted">Role:</span> {{ $e->role }}</p>@endif
                    <p class="m-0 whitespace-pre-line"><span class="text-acpm-muted block">{{ $practical ? 'What I personally did' : 'What I learned' }}</span>{{ $e->contribution }}</p>
                    @if($e->outcome)<p class="m-0 whitespace-pre-line"><span class="text-acpm-muted block">{{ $practical ? 'Decision or outcome' : 'Applied on a project' }}</span>{{ $e->outcome }}</p>@endif
                    @if($e->supervisor_name)<p class="m-0"><span class="text-acpm-muted">Supervisor:</span> {{ $e->supervisor_name }}</p>@endif
                    @if($e->registration_period || $e->logbook_ref)<p class="m-0"><span class="text-acpm-muted">Registration period:</span> {{ $e->registration_period ?: '—' }} · <span class="text-acpm-muted">Logbook entry:</span> {{ $e->logbook_ref ?: '—' }}</p>@endif
                    @if($e->files)
                        <ul class="m-0 pl-5">@foreach($e->files as $fid => $f)<li><a href="{{ $fileUrl($e, $fid) }}" target="_blank" rel="noopener" class="underline">{{ $f['name'] }}</a>@if(! empty($f['note'])) — {{ $f['note'] }}@endif</li>@endforeach</ul>
                    @endif
                    @if($e->reviews->isNotEmpty())
                        <div class="border-t border-acpm-line pt-3">
                            <p class="m-0 mb-1 font-semibold text-[14px]">Decisions</p>
                            <ul class="m-0 p-0 list-none flex flex-col gap-1.5 text-[14px]">
                                @foreach($e->reviews as $r)
                                    <li>{{ $r->decided_on->format('j M Y') }} · revision {{ $r->revision }} · <strong>{{ \App\Models\CandidateReview::DECISIONS[$r->decision] ?? $r->decision }}</strong> by {{ $r->reviewer?->name }} ({{ $r->role }})@if($r->observed)<br><span class="text-acpm-muted">Observed:</span> {{ $r->observed }}@endif @if($r->reasons)<br><span class="text-acpm-muted">Reasons:</span> {{ $r->reasons }}@endif</li>
                                @endforeach
                            </ul>
                        </div>
                    @endif
                    @if($e->revisions->count() > 1)<p class="m-0 text-[13px] text-acpm-muted">{{ $e->revisions->count() }} revisions submitted; each one is kept as it was sent.</p>@endif
                </div>
            </details>

            <div class="flex flex-wrap gap-3 text-[14px]">
                @if($viewer === 'candidate' && $e->isEditable() && $c->status === 'open')
                    <button type="button" wire:click="edit({{ $e->id }})" class="btn btn-outline btn-sm">{{ $e->status === 'returned' ? 'Correct it' : 'Edit' }}</button>
                    <button type="button" wire:click="submit({{ $e->id }})" wire:confirm="Submit this for review?" class="btn btn-primary btn-sm">{{ $e->status === 'returned' ? 'Resubmit' : 'Submit for review' }}</button>
                    @if($e->status === 'draft' && $e->revisions->isEmpty())<button type="button" wire:click="deleteDraft({{ $e->id }})" wire:confirm="Delete this draft?" class="underline text-acpm-muted">Delete draft</button>@endif
                @endif
                @if($service->allowedDecisions($e, auth()->user()) && $reviewing !== $e->id)
                    <button type="button" wire:click="startReview({{ $e->id }})" class="btn btn-primary btn-sm">Record my decision</button>
                @endif
            </div>

            @if($reviewing === $e->id)
                <form wire:submit="decide" class="border border-acpm-line bg-acpm-surface p-5 grid sm:grid-cols-2 gap-4">
                    <fieldset class="sm:col-span-2">
                        <legend class="field-label">Your decision</legend>
                        <div class="flex flex-wrap gap-x-6 gap-y-2 mt-1">
                            @foreach($service->allowedDecisions($e, auth()->user()) as $d)<label class="flex items-center gap-2 text-[15px]"><input type="radio" wire:model.live="review.decision" value="{{ $d }}" class="check"> {{ \App\Models\CandidateReview::DECISIONS[$d] ?? $d }}</label>@endforeach
                        </div>
                        @error('review.decision')<p class="field-error">{{ $message }}</p>@enderror
                    </fieldset>
                    <div class="sm:col-span-2"><label class="field-label" for="rv_obs">{{ $practical ? 'What you observed' : 'Comments' }}</label><textarea id="rv_obs" wire:model="review.observed" rows="3" class="field"></textarea></div>
                    @if(($review['decision'] ?? '') === 'returned')
                        <div class="sm:col-span-2"><label class="field-label" for="rv_reasons">Reasons for returning it <span class="text-acpm-danger">*</span></label><textarea id="rv_reasons" wire:model="review.reasons" rows="3" class="field"></textarea>@error('review.reasons')<p class="field-error">{{ $message }}</p>@enderror</div>
                    @endif
                    <div><label class="field-label" for="rv_date">Date of decision</label><input id="rv_date" type="date" wire:model="review.decided_on" class="field">@error('review.decided_on')<p class="field-error">{{ $message }}</p>@enderror</div>
                    <div class="sm:col-span-2 flex gap-3"><button class="btn btn-primary btn-sm">Record decision</button><button type="button" wire:click="$set('reviewing', null)" class="btn btn-outline btn-sm">Cancel</button></div>
                </form>
            @endif
        </article>
    @empty
        <div class="card p-8 text-center text-acpm-muted">{{ $viewer === 'supervisor' ? 'No work items are waiting for you.' : 'Nothing recorded yet.' }}</div>
    @endforelse
</div>
