<?php

namespace App\Livewire;

use App\Livewire\Concerns\ResolvesStep;
use App\Models\Progress;
use App\Services\EnrolmentService;
use App\Services\ProgressService;
use Livewire\Attributes\On;
use Livewire\Component;

class StepActions extends Component
{
    use ResolvesStep;

    public bool $complete = false;

    public ?string $blocker = null;

    public int $secondsLeft = 0;

    public function mount(string $type, int $id): void
    {
        $this->type = $type;
        $this->id = $id;
        $this->refreshState();
    }

    #[On('video-completed')]
    public function refreshState(): void
    {
        $step = $this->step();
        $enrolment = app(EnrolmentService::class)->enrolment(auth()->user(), $step->getCourse());
        if (! $enrolment) {
            return;
        }
        $p = Progress::where(['enrolment_id' => $enrolment->id, 'progressable_type' => $step::class, 'progressable_id' => $step->id])->first();
        $this->complete = (bool) $p?->completed_at;
        $this->blocker = $this->complete ? null : app(ProgressService::class)->completionBlocker($enrolment, $step);
        $this->secondsLeft = 0;
        if (! $this->complete && $step->timer_seconds && $p?->started_at) {
            $this->secondsLeft = max(0, $step->timer_seconds - (int) $p->started_at->diffInSeconds(now()));
        }
    }

    public function markComplete()
    {
        $step = $this->step();
        $course = $step->getCourse();
        $enrolment = app(EnrolmentService::class)->enrolment(auth()->user(), $course);
        abort_unless($enrolment, 403);

        $result = app(ProgressService::class)->markComplete($enrolment, $step);
        if (! $result['ok']) {
            $this->blocker = $result['message'];
            $this->dispatch('toast', type: 'warn', text: $result['message']);

            return;
        }
        $this->complete = true;
        $this->blocker = null;

        if ($enrolment->fresh()->completed_at) {
            session()->flash('success', 'Congratulations! You have completed '.$course->title.'. Your certificate is on its way.');

            return redirect()->route('my-learning');
        }

        if (setting('auto_advance', true)) {
            $steps = $course->steps();
            $i = $steps->search(fn ($s) => $s->stepKey() === $step->stepKey());
            if ($i !== false && isset($steps[$i + 1])) {
                session()->flash('success', 'Nice work, “'.$step->title.'” is complete.');

                return redirect($steps[$i + 1]->stepUrl());
            }
        }
        $this->dispatch('toast', type: 'success', text: 'Marked as complete');
    }

    public function markIncomplete(): void
    {
        $step = $this->step();
        $enrolment = app(EnrolmentService::class)->enrolment(auth()->user(), $step->getCourse());
        if ($enrolment && ! $enrolment->completed_at) {
            app(ProgressService::class)->markIncomplete($enrolment, $step);
            $this->complete = false;
            $this->refreshState();
        }
    }

    public function render()
    {
        return view('livewire.step-actions');
    }
}
