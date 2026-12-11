<div class="flex flex-col items-center gap-1.5" x-data="{ left: {{ $secondsLeft }} }"
     x-init="if (left > 0) { const t = setInterval(() => { left--; if (left <= 0) { clearInterval(t); $wire.refreshState(); } }, 1000) }">
    @if($complete)
        <button type="button" wire:click="markIncomplete" class="btn btn-md btn-success-done" title="Click to mark as not complete">✓ Completed</button>
    @else
        <button type="button" wire:click="markComplete" wire:loading.attr="disabled" class="btn btn-md btn-success-outline"
                :disabled="left > 0" @disabled($blocker && $secondsLeft === 0)>
            <span wire:loading.remove wire:target="markComplete">Mark as complete</span>
            <span wire:loading wire:target="markComplete">Saving…</span>
        </button>
        <span x-show="left > 0" class="text-[12px] text-acpm-muted">Unlocks in <span x-text="Math.floor(left/60) + ':' + String(left%60).padStart(2,'0')"></span></span>
        @if($blocker && $secondsLeft === 0)
            <span class="text-[12px] text-acpm-muted text-center max-w-[260px]">{{ $blocker }}</span>
        @endif
    @endif
</div>
