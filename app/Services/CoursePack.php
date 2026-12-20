<?php

namespace App\Services;

use App\Models\Course;
use App\Models\CourseCategory;
use App\Models\Lesson;
use App\Models\Question;
use App\Models\Quiz;
use App\Models\VideoFetch;
use App\Services\Bunny\VideoFetcher;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use InvalidArgumentException;

/**
 * Adds courses from a course file (JSON), with their lesson, quiz, answers and a video for Bunny to fetch.
 * The file is never kept in the code, because it holds the quiz answers. Courses that are already there are left alone.
 */
class CoursePack
{
    public const FOLDER = 'imports/courses';

    /** @return list<array{title: string, outcome: string, questions: int, video: bool}> */
    public function run(string $path, bool $try): array
    {
        $pack = json_decode((string) file_get_contents($path), true);
        if (! is_array($pack) || ($pack['format'] ?? null) !== 'acpm-course-pack' || ! is_array($pack['courses'] ?? null)) {
            throw new InvalidArgumentException('This is not a course file from your developer.');
        }
        $rows = [];
        foreach ($pack['courses'] as $i => $c) {
            $this->validate($c, $i + 1);
            $exists = Course::withTrashed()->where('slug', $c['slug'])->exists();
            $rows[] = [
                'title' => $c['title'],
                'outcome' => $exists ? 'Already there, left as it is' : ($try ? 'Will be added' : 'Added'),
                'questions' => count($c['quiz']['questions'] ?? []),
                'video' => ! empty($c['video_url']),
            ];
        }
        if (! $try) {
            DB::transaction(function () use ($pack) {
                foreach ($pack['courses'] as $c) {
                    if (! Course::withTrashed()->where('slug', $c['slug'])->exists()) {
                        $this->add($c);
                    }
                }
            });
        }

        return $rows;
    }

    private function validate(mixed $c, int $n): void
    {
        $bad = fn (string $why) => throw new InvalidArgumentException("Course $n in the file: $why");
        if (! is_array($c) || empty($c['title']) || empty($c['slug']) || ! is_array($c['lesson'] ?? null)) {
            $bad('the title, address or lesson is missing.');
        }
        if (! empty($c['video_url']) && ! VideoFetcher::canFetch($c['video_url'])) {
            $bad('the video link is not one Bunny can fetch.');
        }
        foreach ($c['quiz']['questions'] ?? [] as $q) {
            if (! isset(Question::TYPES[$q['type'] ?? '']) || empty($q['prompt']) || empty($q['answers']) || ! collect($q['answers'])->contains('correct', true)) {
                $bad('a quiz question has no right answer.');
            }
        }
    }

    private function add(array $c): void
    {
        $category = CourseCategory::firstOrCreate(['name' => $c['category'] ?? 'Construction Industry Conversations'], ['slug' => Str::slug($c['category'] ?? 'Construction Industry Conversations')]);
        $course = Course::create([
            'title' => $c['title'], 'slug' => $c['slug'], 'summary' => $c['summary'] ?? null, 'description' => $c['description'] ?? null,
            'category_id' => $category->id, 'format' => $c['format'] ?? 'conversation', 'cpd_credits' => $c['cpd_credits'] ?? 0,
            'access_mode' => $c['access_mode'] ?? 'buy', 'price_cents' => (int) ($c['price_cents'] ?? 0),
            'linear_progression' => true, 'certificate_enabled' => true, 'status' => 'draft',
        ]);
        $lesson = Lesson::create([
            'course_id' => $course->id, 'title' => $c['lesson']['title'], 'slug' => Str::slug($c['lesson']['title']),
            'body' => $c['lesson']['body'] ?? null, 'sort' => 1, 'drip_type' => 'none',
        ]);
        if (! empty($c['quiz']['questions'])) {
            $quiz = Quiz::create([
                'course_id' => $course->id, 'title' => $c['quiz']['title'], 'slug' => Str::slug($c['quiz']['title']),
                'description' => '<p>Pass mark: '.(int) ($c['quiz']['pass_percent'] ?? 70).'%</p>',
                'pass_percent' => (int) ($c['quiz']['pass_percent'] ?? 70), 'partial_credit' => (bool) ($c['quiz']['partial_credit'] ?? false),
                'show_feedback' => true, 'show_correct_answers' => false, 'required_for_completion' => true, 'sort' => 1000,
            ]);
            foreach (array_values($c['quiz']['questions']) as $i => $q) {
                $question = $quiz->questions()->create(['type' => $q['type'], 'prompt' => '<p>'.e($q['prompt']).'</p>', 'points' => $q['points'] ?? 1, 'sort' => $i + 1]);
                foreach (array_values($q['answers']) as $j => $a) {
                    $question->answers()->create(['text' => $a['text'], 'is_correct' => (bool) ($a['correct'] ?? false), 'sort' => $j + 1]);
                }
            }
        }
        if (! empty($c['video_url'])) {
            VideoFetch::create([
                'lesson_id' => $lesson->id, 'source_url' => $c['video_url'], 'title' => $c['title'],
                'publish_when_ready' => (bool) ($c['publish_when_ready'] ?? false),
            ]);
        }
    }
}
