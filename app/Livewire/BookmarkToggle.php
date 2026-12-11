<?php

namespace App\Livewire;

use App\Livewire\Concerns\ResolvesStep;
use App\Models\Bookmark;
use Livewire\Component;

class BookmarkToggle extends Component
{
    use ResolvesStep;

    public bool $saved = false;

    public function mount(string $type, int $id): void
    {
        $this->type = $type;
        $this->id = $id;
        $this->saved = Bookmark::where(['user_id' => auth()->id(), 'bookmarkable_type' => $this->stepClass(), 'bookmarkable_id' => $id])->exists();
    }

    public function toggle(): void
    {
        $q = Bookmark::where(['user_id' => auth()->id(), 'bookmarkable_type' => $this->stepClass(), 'bookmarkable_id' => $this->id]);
        if ($q->exists()) {
            $q->delete();
            $this->saved = false;
        } else {
            Bookmark::create(['user_id' => auth()->id(), 'bookmarkable_type' => $this->stepClass(), 'bookmarkable_id' => $this->id]);
            $this->saved = true;
        }
        $this->dispatch('toast', type: 'success', text: $this->saved ? 'Saved to your bookmarks' : 'Bookmark removed');
    }

    public function render()
    {
        return <<<'BLADE'
        <button type="button" wire:click="toggle" class="shrink-0 w-11 h-11 border border-acpm-line flex items-center justify-center {{ $saved ? 'text-acpm-gold border-acpm-gold' : 'text-acpm-muted hover:text-acpm-ink' }}" aria-label="{{ $saved ? 'Remove bookmark' : 'Bookmark this step' }}" aria-pressed="{{ $saved ? 'true' : 'false' }}" title="{{ $saved ? 'Bookmarked' : 'Bookmark' }}">
            <svg width="18" height="18" viewBox="0 0 24 24" fill="{{ $saved ? 'currentColor' : 'none' }}" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M6 3h12v18l-6-4-6 4z"/></svg>
        </button>
        BLADE;
    }
}
