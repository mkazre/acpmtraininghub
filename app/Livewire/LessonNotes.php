<?php

namespace App\Livewire;

use App\Livewire\Concerns\ResolvesStep;
use App\Models\LessonNote;
use Livewire\Component;

class LessonNotes extends Component
{
    use ResolvesStep;

    public int $courseId;

    public string $body = '';

    public ?string $savedAt = null;

    public function mount(int $courseId, string $type, int $id): void
    {
        $this->courseId = $courseId;
        $this->type = $type;
        $this->id = $id;
        $note = $this->query()->first();
        $this->body = (string) $note?->body;
        $this->savedAt = $note?->updated_at?->diffForHumans();
    }

    protected function query()
    {
        return LessonNote::where(['user_id' => auth()->id(), 'notable_type' => $this->stepClass(), 'notable_id' => $this->id]);
    }

    public function updatedBody(): void
    {
        $this->validate(['body' => 'nullable|string|max:20000']);
        LessonNote::updateOrCreate(
            ['user_id' => auth()->id(), 'notable_type' => $this->stepClass(), 'notable_id' => $this->id],
            ['course_id' => $this->courseId, 'body' => $this->body]
        );
        $this->savedAt = 'just now';
    }

    public function render()
    {
        return <<<'BLADE'
        <div class="flex flex-col gap-3 max-w-[760px]">
            <p class="m-0 text-[14px] text-acpm-muted">Private notes, visible only to you. They save automatically and are collected under <a href="{{ route('my-learning.notes') }}">My notes</a>.</p>
            <textarea wire:model.live.debounce.800ms="body" class="field !min-h-[220px] leading-relaxed" placeholder="Type your notes for this lesson…"></textarea>
            <p class="m-0 text-[13px] text-acpm-muted h-5">
                <span wire:loading wire:target="body">Saving…</span>
                <span wire:loading.remove wire:target="body">@if($savedAt) Saved {{ $savedAt }} @endif</span>
            </p>
        </div>
        BLADE;
    }
}
