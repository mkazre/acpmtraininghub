<?php

namespace App\Livewire;

use App\Models\Quiz;
use App\Models\QuizAttempt;
use App\Models\Webhook;
use App\Services\EnrolmentService;
use App\Services\QuizGrader;
use Livewire\Component;

class QuizPlayer extends Component
{
    public Quiz $quiz;

    public ?int $attemptId = null;

    public array $answers = [];

    public int $current = 0;

    public string $view = 'intro'; // intro|taking|result

    public array $order = []; // per-question shuffled answer order / sorting state

    public function mount(Quiz $quiz): void
    {
        $this->quiz = $quiz;
        $open = $this->user() ? QuizAttempt::where('user_id', $this->user()->id)->where('quiz_id', $quiz->id)->whereNull('submitted_at')->latest()->first() : null;
        if ($open && ($open->secondsRemaining() === null || $open->secondsRemaining() > 0)) {
            $this->resumeAttempt($open);
        }
    }

    protected function user()
    {
        return auth()->user();
    }

    protected function grader(): QuizGrader
    {
        return app(QuizGrader::class);
    }

    protected function enrolled(): bool
    {
        return (bool) app(EnrolmentService::class)->enrolment($this->user(), $this->quiz->course);
    }

    public function start(): void
    {
        abort_unless($this->user() && $this->enrolled(), 403);
        if ($err = $this->grader()->canAttempt($this->user(), $this->quiz)) {
            $this->dispatch('toast', type: 'warn', text: $err);

            return;
        }
        $this->resumeAttempt($this->grader()->start($this->user(), $this->quiz));
    }

    protected function resumeAttempt(QuizAttempt $attempt): void
    {
        $this->attemptId = $attempt->id;
        $this->answers = $attempt->answers ?? [];
        $this->view = 'taking';
        $this->current = 0;
        foreach ($this->grader()->questionsFor($attempt) as $q) {
            $ids = $q->answers->pluck('id')->all();
            if ($q->type === 'matching') {
                $keys = $q->answers->pluck('match_key')->unique()->values()->all();
                mt_srand($attempt->id * 1000 + $q->id);
                shuffle($keys);
                $this->order[$q->id] = $keys;
                continue;
            }
            if ($this->quiz->randomise_answers || $q->type === 'sorting') {
                mt_srand($attempt->id * 1000 + $q->id);
                shuffle($ids);
            }
            $this->order[$q->id] = $ids;
            if ($q->type === 'sorting' && empty($this->answers[$q->id])) {
                $this->answers[$q->id] = $ids;
            }
        }
        mt_srand();
    }

    public function moveSort(int $qid, int $index, int $dir): void
    {
        $list = array_values($this->answers[$qid] ?? []);
        $j = $index + $dir;
        if (isset($list[$index], $list[$j])) {
            [$list[$index], $list[$j]] = [$list[$j], $list[$index]];
            $this->answers[$qid] = $list;
        }
    }

    public function go(int $i): void
    {
        $this->saveDraft();
        $this->current = max(0, $i);
    }

    public function saveDraft(): void
    {
        if ($this->attemptId) {
            QuizAttempt::whereKey($this->attemptId)->where('user_id', $this->user()->id)->whereNull('submitted_at')->update(['answers' => json_encode($this->answers)]);
        }
    }

    public function submit(): void
    {
        $attempt = QuizAttempt::where('user_id', $this->user()->id)->whereNull('submitted_at')->findOrFail($this->attemptId);
        $this->grader()->submit($attempt, $this->answers);
        Webhook::dispatchEvent('quiz.submitted', ['user' => $this->user()->email, 'quiz' => $this->quiz->title, 'percent' => $attempt->percent, 'passed' => $attempt->passed]);
        $this->view = 'result';
        app(\App\Services\BadgeService::class)->evaluate($this->user());
    }

    public function backToIntro(): void
    {
        $this->reset(['attemptId', 'answers', 'current', 'order']);
        $this->view = 'intro';
    }

    public function render()
    {
        $user = $this->user();
        $attempt = $this->attemptId ? QuizAttempt::find($this->attemptId) : null;
        $questions = $attempt ? $this->grader()->questionsFor($attempt) : collect();
        $history = $user ? QuizAttempt::where('user_id', $user->id)->where('quiz_id', $this->quiz->id)->whereNotNull('submitted_at')->latest('submitted_at')->get() : collect();

        return view('livewire.quiz-player', [
            'attempt' => $attempt,
            'questions' => $questions,
            'history' => $history,
            'questionCount' => $this->quiz->question_limit ?: $this->quiz->questions()->count(),
            'blocked' => $user ? $this->grader()->canAttempt($user, $this->quiz) : null,
            'passedBefore' => $history->contains('passed', true),
            'enrolled' => $user && $this->enrolled(),
        ]);
    }
}
