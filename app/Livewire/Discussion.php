<?php

namespace App\Livewire;

use App\Livewire\Concerns\ResolvesStep;
use App\Models\Comment;
use Livewire\Component;

class Discussion extends Component
{
    use ResolvesStep;

    public string $body = '';

    public ?int $replyTo = null;

    public string $reply = '';

    public function mount(string $type, int $id): void
    {
        $this->type = $type;
        $this->id = $id;
    }

    public function post(): void
    {
        $this->validate(['body' => 'required|string|min:3|max:3000']);
        Comment::create([
            'user_id' => auth()->id(),
            'commentable_type' => $this->stepClass(),
            'commentable_id' => $this->id,
            'body' => $this->body,
            'is_approved' => ! setting('moderate_discussions', false),
        ]);
        $this->reset('body');
        $this->dispatch('toast', type: 'success', text: setting('moderate_discussions', false) ? 'Thanks! Your question will appear once approved.' : 'Posted');
    }

    public function postReply(): void
    {
        $this->validate(['reply' => 'required|string|min:2|max:3000']);
        $parent = Comment::where('commentable_type', $this->stepClass())->where('commentable_id', $this->id)->findOrFail($this->replyTo);
        Comment::create([
            'user_id' => auth()->id(),
            'commentable_type' => $this->stepClass(),
            'commentable_id' => $this->id,
            'parent_id' => $parent->id,
            'body' => $this->reply,
            'is_answer' => auth()->user()->hasAnyRole(['facilitator', 'admin']),
        ]);
        $this->reset('reply', 'replyTo');
    }

    public function delete(int $commentId): void
    {
        $c = Comment::findOrFail($commentId);
        abort_unless($c->user_id === auth()->id() || auth()->user()->hasAnyRole(['admin', 'facilitator']), 403);
        $c->delete();
    }

    public function render()
    {
        $comments = Comment::with(['user.roles', 'replies.user.roles'])
            ->where('commentable_type', $this->stepClass())->where('commentable_id', $this->id)
            ->whereNull('parent_id')
            ->where(fn ($q) => $q->where('is_approved', true)->orWhere('user_id', auth()->id()))
            ->latest()->get();

        return view('livewire.discussion', ['comments' => $comments]);
    }
}
