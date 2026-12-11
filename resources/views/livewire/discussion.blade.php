<div class="flex flex-col gap-6 max-w-[760px]">
    <form wire:submit="post" class="flex flex-col gap-3">
        <label for="disc-body" class="field-label !mb-0">Ask a question or share an insight</label>
        <textarea id="disc-body" wire:model="body" class="field !min-h-[100px]" placeholder="Facilitators and fellow learners can reply…"></textarea>
        @error('body')<p class="field-error !mt-0">{{ $message }}</p>@enderror
        <div><button class="btn btn-primary btn-sm">Post</button></div>
    </form>

    @forelse($comments as $c)
        <div class="flex gap-4" wire:key="c{{ $c->id }}">
            <span class="shrink-0 w-10 h-10 rounded-full bg-acpm-navy text-white text-[14px] font-semibold flex items-center justify-center">{{ $c->user->initials }}</span>
            <div class="flex-1 min-w-0 flex flex-col gap-2">
                <div class="flex flex-wrap items-center gap-2 text-[14px]">
                    <strong>{{ $c->user->first_name }} {{ mb_substr((string) $c->user->last_name, 0, 1) }}.</strong>
                    @if($c->user->hasAnyRole(['facilitator', 'admin']))<span class="chip chip-gold !py-0.5 !text-[11px]">Facilitator</span>@endif
                    <span class="text-acpm-muted">{{ $c->created_at->diffForHumans() }}</span>
                    @if(! $c->is_approved)<span class="chip chip-warn !py-0.5 !text-[11px]">Awaiting approval</span>@endif
                </div>
                <p class="m-0 whitespace-pre-line">{{ $c->body }}</p>
                <div class="flex gap-4 text-[13px] font-semibold">
                    <button type="button" wire:click="$set('replyTo', {{ $c->id }})" class="text-acpm-link">Reply</button>
                    @if($c->user_id === auth()->id() || auth()->user()->hasAnyRole(['admin', 'facilitator']))
                        <button type="button" wire:click="delete({{ $c->id }})" wire:confirm="Delete this post?" class="text-acpm-muted hover:text-acpm-danger">Delete</button>
                    @endif
                </div>
                @foreach($c->replies as $r)
                    <div class="flex gap-3 mt-2 pl-4 border-l-2 {{ $r->is_answer ? 'border-acpm-success' : 'border-acpm-line' }}" wire:key="r{{ $r->id }}">
                        <div class="flex-1 min-w-0">
                            <p class="m-0 text-[14px]"><strong>{{ $r->user->first_name }}</strong>
                                @if($r->user->hasAnyRole(['facilitator', 'admin']))<span class="chip chip-gold !py-0.5 !text-[11px] ml-1">Facilitator</span>@endif
                                <span class="text-acpm-muted ml-1">{{ $r->created_at->diffForHumans() }}</span></p>
                            <p class="m-0 mt-1 text-[15px] whitespace-pre-line">{{ $r->body }}</p>
                        </div>
                    </div>
                @endforeach
                @if($replyTo === $c->id)
                    <form wire:submit="postReply" class="flex flex-col gap-2 mt-2">
                        <textarea wire:model="reply" class="field !min-h-[70px]" placeholder="Write a reply…" autofocus></textarea>
                        <div class="flex gap-2"><button class="btn btn-primary btn-sm">Reply</button><button type="button" wire:click="$set('replyTo', null)" class="btn btn-outline btn-sm">Cancel</button></div>
                    </form>
                @endif
            </div>
        </div>
    @empty
        <p class="m-0 text-acpm-muted">No questions yet. Be the first to start the conversation.</p>
    @endforelse
</div>
