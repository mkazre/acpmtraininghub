<?php

namespace App\Services;

use App\Models\Question;
use App\Models\Quiz;
use App\Models\QuizAttempt;
use App\Models\User;
use App\Notifications\LmsNotification;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

class QuizGrader
{
    public function __construct(protected ProgressService $progress, protected EnrolmentService $enrolments) {}

    public function canAttempt(User $user, Quiz $quiz): ?string
    {
        $attempts = QuizAttempt::where('user_id', $user->id)->where('quiz_id', $quiz->id)->whereNotNull('submitted_at');
        if ($quiz->max_attempts && (clone $attempts)->count() >= $quiz->max_attempts) {
            return 'You have used all '.$quiz->max_attempts.' attempts for this quiz.';
        }
        if ($quiz->retake_cooldown_hours && ($last = (clone $attempts)->latest('submitted_at')->first())) {
            $next = $last->submitted_at->clone()->addHours($quiz->retake_cooldown_hours);
            if ($next->isFuture() && ! $last->passed) {
                return 'You can retake this quiz from '.$next->format('j M Y H:i').'.';
            }
        }

        return null;
    }

    public function start(User $user, Quiz $quiz): QuizAttempt
    {
        $open = QuizAttempt::where('user_id', $user->id)->where('quiz_id', $quiz->id)->whereNull('submitted_at')->latest()->first();
        if ($open && ($open->secondsRemaining() === null || $open->secondsRemaining() > 0)) {
            return $open;
        }
        if ($open) {
            $this->submit($open, $open->answers ?? []);
        }

        $ids = $quiz->questions()->pluck('id');
        if ($quiz->randomise_questions) {
            $ids = $ids->shuffle();
        }
        if ($quiz->question_limit) {
            $ids = $ids->take($quiz->question_limit);
        }

        return QuizAttempt::create([
            'quiz_id' => $quiz->id,
            'user_id' => $user->id,
            'question_ids' => $ids->values()->all(),
            'started_at' => now(),
            'answers' => [],
        ]);
    }

    public function questionsFor(QuizAttempt $attempt): Collection
    {
        $qs = Question::with('answers')->whereIn('id', $attempt->question_ids ?? [])->get()->keyBy('id');

        return collect($attempt->question_ids)->map(fn ($id) => $qs->get($id))->filter()->values();
    }

    public function submit(QuizAttempt $attempt, array $answers): QuizAttempt
    {
        $quiz = $attempt->quiz;
        $questions = $this->questionsFor($attempt);
        $score = 0;
        $max = 0;
        $pending = false;
        $results = [];

        foreach ($questions as $q) {
            $max += $q->points;
            $given = $answers[$q->id] ?? null;
            [$correct, $earned, $needsReview] = $this->grade($q, $given);
            $pending = $pending || $needsReview;
            $score += $earned;
            $results[$q->id] = [
                'correct' => $correct,
                'earned' => $earned,
                'points' => $q->points,
                'pending' => $needsReview,
                'feedback' => $needsReview ? null : ($correct ? $q->correct_feedback : $q->incorrect_feedback),
            ];
        }

        $percent = $max > 0 ? round($score / $max * 100, 2) : 100;
        $attempt->fill([
            'answers' => $answers,
            'results' => $results,
            'submitted_at' => now(),
            'score' => $score,
            'max_score' => $max,
            'percent' => $percent,
            'passed' => $pending ? null : $percent >= $quiz->pass_percent,
            'status' => $pending ? 'pending_review' : 'graded',
        ])->save();

        $this->afterGrading($attempt);

        return $attempt;
    }

    /** Called after auto grading and after a facilitator grades essays. */
    public function afterGrading(QuizAttempt $attempt): void
    {
        $quiz = $attempt->quiz;
        $user = $attempt->user;

        if ($attempt->status === 'graded') {
            $user->notify(new LmsNotification('quiz_result', [
                'subject' => 'Quiz result: '.$quiz->title,
                'heading' => $attempt->passed ? 'You passed '.$quiz->title : 'Quiz result for '.$quiz->title,
                'lines' => [
                    'Your score: '.rtrim(rtrim(number_format($attempt->percent, 2), '0'), '.').'% (pass mark '.$quiz->pass_percent.'%).',
                    $attempt->passed ? 'Well done, you can continue with the programme.' : 'You can review the feedback and try again if attempts remain.',
                ],
                'action' => ['View result', route('quizzes.show', [$quiz->course, $quiz])],
            ]));
        }

        if ($attempt->passed && $quiz->course) {
            $enrolment = $this->enrolments->enrolment($user, $quiz->course);
            if ($enrolment) {
                $this->progress->markComplete($enrolment, $quiz, true);
            }
        }
    }

    /** @return array{0: bool, 1: float, 2: bool} correct, points earned, needs manual review */
    public function grade(Question $q, $given): array
    {
        $answers = $q->answers;

        switch ($q->type) {
            case 'single':
            case 'true_false':
                $correct = $answers->firstWhere('is_correct', true);

                return $this->result($correct && (string) $given === (string) $correct->id, $q->points);

            case 'multiple':
                $expected = $answers->where('is_correct', true)->pluck('id')->map('strval')->sort()->values()->all();
                $given = collect((array) $given)->map('strval')->unique()->sort()->values()->all();
                if ($q->quiz?->partial_credit && $expected) {
                    // Part marks, as ClassMarker did: a share of the points for each right answer, less one share for each wrong one.
                    $right = count(array_intersect($given, $expected));
                    $wrong = count($given) - $right;
                    $earned = round($q->points * max(0, $right - $wrong) / count($expected), 2);

                    return [$expected === $given, $earned, false];
                }

                return $this->result($expected === $given, $q->points);

            case 'free_text':
                $accepted = $answers->pluck('text')->map(fn ($t) => $this->norm($t))->all();

                return $this->result(in_array($this->norm((string) $given), $accepted, true), $q->points);

            case 'fill_blank':
                // prompt contains {blank} markers; answers are the accepted values in order (use | for alternatives)
                $expected = $answers->sortBy('sort')->values();
                $given = array_values((array) $given);
                if ($expected->isEmpty()) {
                    return $this->result(false, $q->points);
                }
                $right = 0;
                foreach ($expected as $i => $a) {
                    $alts = array_map(fn ($t) => $this->norm($t), explode('|', $a->text));
                    if (in_array($this->norm((string) ($given[$i] ?? '')), $alts, true)) {
                        $right++;
                    }
                }
                $earned = round($q->points * $right / $expected->count(), 2);

                return [$right === $expected->count(), $earned, false];

            case 'sorting':
                $expected = $answers->sortBy('sort_position')->pluck('id')->map('strval')->values()->all();
                $given = collect((array) $given)->map('strval')->values()->all();

                return $this->result($expected === $given, $q->points);

            case 'matching':
                // given: [answer_id => chosen match_key]
                $total = $answers->count();
                $right = $answers->filter(fn ($a) => isset($given[$a->id]) && (string) $given[$a->id] === (string) $a->match_key)->count();
                $earned = $total ? round($q->points * $right / $total, 2) : 0;

                return [$total > 0 && $right === $total, $earned, false];

            case 'essay':
                return [false, 0, true];
        }

        return [false, 0, false];
    }

    protected function result(bool $ok, float $points): array
    {
        return [$ok, $ok ? $points : 0, false];
    }

    protected function norm(string $s): string
    {
        return Str::lower(trim(preg_replace('/\s+/', ' ', $s)));
    }

    /** Facilitator grading of essay answers. $grades: [question_id => points] */
    public function gradeManually(QuizAttempt $attempt, array $grades): QuizAttempt
    {
        $results = $attempt->results ?? [];
        $score = 0;
        foreach ($results as $qid => &$r) {
            if (! empty($r['pending']) && array_key_exists($qid, $grades)) {
                $r['earned'] = min((float) $grades[$qid], (float) $r['points']);
                $r['correct'] = $r['earned'] >= $r['points'];
                $r['pending'] = false;
            }
            $score += (float) $r['earned'];
        }
        unset($r);

        $stillPending = collect($results)->contains(fn ($r) => ! empty($r['pending']));
        $percent = $attempt->max_score > 0 ? round($score / $attempt->max_score * 100, 2) : 100;
        $attempt->fill([
            'results' => $results,
            'score' => $score,
            'percent' => $percent,
            'status' => $stillPending ? 'pending_review' : 'graded',
            'passed' => $stillPending ? null : $percent >= $attempt->quiz->pass_percent,
        ])->save();

        if (! $stillPending) {
            $this->afterGrading($attempt);
        }

        return $attempt;
    }
}
