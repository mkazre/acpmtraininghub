<section class="card p-7 flex flex-col gap-5">
    <div>
        <p class="eyebrow">Tracks 3 and 4</p>
        <h3 class="h-app !text-[20px] m-0">Mentorship Hour and Value-Chain Masterclasses</h3>
        <p class="m-0 mt-1 text-acpm-muted text-[15px]">Your session calendar and attendance. After a session, record your exercise or case output and link it to a development plan action. Your mentor reviews how you applied it.</p>
    </div>
    @foreach(['Coming up' => $upcoming, 'Past sessions' => $past] as $heading => $list)
        <div>
            <p class="m-0 mb-2 font-semibold">{{ $heading }}</p>
            @forelse($list as $s)
                @php $a = $mine[$s->id] ?? null; @endphp
                <article class="border border-acpm-line p-5 mb-3" wire:key="ses_{{ $s->id }}">
                    <div class="flex flex-wrap justify-between gap-2">
                        <div>
                            <p class="m-0 font-semibold">{{ $s->title }}</p>
                            <p class="m-0 text-[14px] text-acpm-muted">{{ $s->starts_at?->format('l j F Y, H:i') }}{{ $s->ends_at ? '–'.$s->ends_at->format('H:i') : '' }} · {{ $s->track?->label() }}{{ $s->value_chain ? ' · '.$s->value_chain : '' }}{{ $s->facilitator ? ' · '.$s->facilitator : '' }}</p>
                            @if($s->location)<p class="m-0 text-[14px]">{{ $s->location }}</p>@endif
                            @if($s->exercise)<p class="m-0 mt-1 text-[14px]"><span class="text-acpm-muted">Exercise:</span> {{ $s->exercise }}</p>@endif
                            @if($s->cpd_reference)<p class="m-0 text-[13px] text-acpm-muted">CPD: {{ $s->cpd_reference }}</p>@endif
                        </div>
                        <span class="chip {{ ($a?->status) === 'attended' ? 'chip-success' : (($a?->status) === 'absent' ? 'chip-danger' : 'chip-muted') }}">{{ $a ? \App\Models\CandidateSessionAttendance::STATUSES[$a->status] : 'Open to your cohort' }}</span>
                    </div>
                    @if($a?->output)
                        <p class="m-0 mt-3 text-[15px] whitespace-pre-line"><span class="text-acpm-muted text-[13px] block">Output</span>{{ $a->output }}</p>
                        @if($a->action)<p class="m-0 text-[13px] text-acpm-muted">Linked action: {{ $a->action->title }}</p>@endif
                    @endif
                    @if($a?->review_note)<p class="m-0 mt-2 text-[15px]"><span class="text-acpm-muted text-[13px] block">Mentor review ({{ $a->reviewer?->name }}, {{ $a->reviewed_at?->format('j M Y') }})</span>{{ $a->review_note }}</p>@endif

                    @if($viewer === 'candidate' && $c->status === 'open' && $editing !== $s->id && ($s->starts_at?->isPast() ?? true))
                        <button type="button" wire:click="edit({{ $s->id }})" class="mt-3 btn btn-outline btn-sm">{{ $a?->output ? 'Update my output' : 'Record my output' }}</button>
                    @endif
                    @if($editing === $s->id)
                        <form wire:submit="save" class="mt-3 grid gap-3">
                            <textarea wire:model="output.output" rows="4" class="field" placeholder="The exercise or case output, and where you applied it" aria-label="Output"></textarea>
                            @error('output.output')<p class="field-error">{{ $message }}</p>@enderror
                            <select wire:model="output.action_id" class="field" aria-label="Linked action"><option value="">Link to a development plan action (optional)</option>@foreach($actions as $act)<option value="{{ $act->id }}">{{ $act->title }}</option>@endforeach</select>
                            <div class="flex gap-3"><button class="btn btn-primary btn-sm">Save</button><button type="button" wire:click="$set('editing', null)" class="btn btn-outline btn-sm">Cancel</button></div>
                        </form>
                    @endif
                    @if(in_array($viewer, ['mentor', 'staff']) && $a?->output && ! $a->review_note)
                        <div class="mt-3 grid gap-2">
                            <textarea wire:model="reviewNote" rows="2" class="field" placeholder="Your review of how it was applied" aria-label="Review"></textarea>
                            @error('reviewNote')<p class="field-error">{{ $message }}</p>@enderror
                            <div><button type="button" wire:click="review({{ $s->id }})" class="btn btn-primary btn-sm">Save review</button></div>
                        </div>
                    @endif
                </article>
            @empty
                <p class="m-0 text-acpm-muted text-[15px]">None.</p>
            @endforelse
        </div>
    @endforeach
</section>
