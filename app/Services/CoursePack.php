<?php

namespace App\Services;

use App\Models\CertificateTemplate;
use App\Models\Course;
use App\Models\CourseCategory;
use App\Models\FormDefinition;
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
        $slugs = collect($pack['courses'])->pluck('slug')->filter()->all();
        foreach ($pack['courses'] as $i => $c) {
            $this->validate($c, $i + 1, $slugs);
            $exists = Course::withTrashed()->where('slug', $c['slug'])->exists();
            $rows[] = [
                'title' => $c['title'],
                'outcome' => $exists ? 'Already there, left as it is' : ($try ? 'Will be added' : 'Added'),
                'questions' => collect($this->chapters($c))->sum(fn ($l) => count($l['quiz']['questions'] ?? [])),
                'video' => collect($this->chapters($c))->contains(fn ($l) => ! empty($l['video_url'])),
                'bundle' => count($c['bundled'] ?? []),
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

    /** The lessons of a course: the newer "lessons" list, or the older single lesson with its quiz and video. */
    private function chapters(array $c): array
    {
        if (is_array($c['lessons'] ?? null)) {
            return array_values($c['lessons']);
        }

        // a single lesson's video keeps the course's name at Bunny, as before
        return is_array($c['lesson'] ?? null) ? [['quiz' => $c['quiz'] ?? null, 'video_url' => $c['video_url'] ?? null, 'video_title' => $c['title'] ?? null] + $c['lesson']] : [];
    }

    private function validate(mixed $c, int $n, array $slugs = []): void
    {
        $bad = fn (string $why) => throw new InvalidArgumentException("Course $n in the file: $why");
        $bundle = is_array($c) && ($c['format'] ?? null) === 'bundle';
        if (! is_array($c) || empty($c['title']) || empty($c['slug']) || (! $bundle && ! $this->chapters($c))) {
            $bad('the title, address or lesson is missing.');
        }
        if ($bundle) {
            foreach ((array) ($c['bundled'] ?? []) as $item) {
                $slug = (string) ($item['slug'] ?? '');
                if (! in_array($slug, $slugs, true) && ! Course::where('slug', $slug)->exists()) {
                    $bad('"'.$c['title'].'" needs the programme "'.$slug.'", which is not on the website. Import its course file first.');
                }
            }
        }
        foreach ($this->chapters($c) as $lesson) {
            if (empty($lesson['title'])) {
                $bad('a lesson has no title.');
            }
            if (! empty($lesson['video_url']) && ! VideoFetcher::canFetch($lesson['video_url'])) {
                $bad('the video link is not one Bunny can fetch.');
            }
            foreach ($lesson['quiz']['questions'] ?? [] as $q) {
                if (! isset(Question::TYPES[$q['type'] ?? '']) || empty($q['prompt']) || empty($q['answers']) || ! collect($q['answers'])->contains('correct', true)) {
                    $bad('a quiz question has no right answer.');
                }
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
            'cpd_activity_code' => $c['cpd_activity_code'] ?? null,
            'certificate_template_id' => empty($c['certificate']) ? null : CertificateTemplate::where('name', $c['certificate'])->value('id'),
            'enrol_form_id' => empty($c['enrol_form']) ? null : FormDefinition::where('slug', $c['enrol_form'])->value('id'),
        ]);
        foreach (array_values((array) ($c['bundled'] ?? [])) as $i => $item) {
            if ($child = Course::where('slug', $item['slug'] ?? '')->first()) {
                $course->bundledCourses()->attach($child->id, ['sort' => $i + 1, 'label' => $item['label'] ?? null]);
            }
        }
        foreach ($this->chapters($c) as $n => $l) {
            $lesson = Lesson::create([
                'course_id' => $course->id, 'title' => $l['title'], 'slug' => Str::slug($l['title']),
                'body' => $l['body'] ?? null, 'sort' => $n + 1, 'drip_type' => 'none',
            ]);
            if (! empty($l['quiz']['questions'])) {
                $this->addQuiz($course, $lesson, $l['quiz'], $n + 1);
            }
            if (! empty($l['video_url'])) {
                VideoFetch::create([
                    'lesson_id' => $lesson->id, 'source_url' => $l['video_url'], 'title' => $l['video_title'] ?? ($c['title'].': '.$l['title']),
                    'publish_when_ready' => (bool) ($c['publish_when_ready'] ?? false),
                ]);
            }
        }
    }

    /** A quiz that belongs to its lesson and comes straight after it. */
    private function addQuiz(Course $course, Lesson $lesson, array $q, int $n): void
    {
        $quiz = Quiz::create([
            'course_id' => $course->id, 'lesson_id' => $lesson->id, 'title' => $q['title'], 'slug' => Str::slug($q['title']),
            'description' => '<p>Pass mark: '.(int) ($q['pass_percent'] ?? 70).'%</p>',
            'pass_percent' => (int) ($q['pass_percent'] ?? 70), 'partial_credit' => (bool) ($q['partial_credit'] ?? false),
            'show_feedback' => true, 'show_correct_answers' => false, 'required_for_completion' => true, 'sort' => $n,
        ]);
        foreach (array_values($q['questions']) as $i => $question) {
            $row = $quiz->questions()->create(['type' => $question['type'], 'prompt' => '<p>'.e($question['prompt']).'</p>', 'points' => $question['points'] ?? 1, 'sort' => $i + 1]);
            foreach (array_values($question['answers']) as $j => $a) {
                $row->answers()->create(['text' => $a['text'], 'is_correct' => (bool) ($a['correct'] ?? false), 'sort' => $j + 1]);
            }
        }
    }
}
