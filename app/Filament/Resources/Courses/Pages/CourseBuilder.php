<?php

namespace App\Filament\Resources\Courses\Pages;

use App\Filament\Resources\Courses\CourseResource;
use App\Filament\Resources\Lessons\LessonResource;
use App\Filament\Resources\Quizzes\QuizResource;
use App\Models\Course;
use App\Models\CourseSection;
use App\Models\Lesson;
use App\Models\Quiz;
use App\Models\Topic;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\Concerns\InteractsWithRecord;
use Filament\Resources\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Str;

/**
 * LearnDash-style drag & drop curriculum builder:
 * sections → lessons → topics, with quizzes at lesson, section or course (final) level.
 */
class CourseBuilder extends Page
{
    use InteractsWithRecord;

    protected static string $resource = CourseResource::class;

    protected string $view = 'filament.course-builder';

    public string $newSection = '';

    public array $newLesson = [];

    public array $newTopic = [];

    public function mount(int|string $record): void
    {
        $this->record = $this->resolveRecord($record);
    }

    public function getTitle(): string
    {
        return 'Curriculum: '.$this->record->title;
    }

    public function getBreadcrumbs(): array
    {
        return [
            CourseResource::getUrl() => 'Programmes',
            CourseResource::getUrl('edit', ['record' => $this->record]) => Str::limit($this->record->title, 40),
            '#' => 'Curriculum',
        ];
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('settings')->label('Programme settings')->icon(Heroicon::OutlinedCog6Tooth)->color('gray')
                ->url(CourseResource::getUrl('edit', ['record' => $this->record])),
            Action::make('preview')->label('Preview as learner')->icon(Heroicon::OutlinedEye)
                ->url(route('courses.show', $this->record), shouldOpenInNewTab: true),
        ];
    }

    protected function course(): Course
    {
        return $this->record;
    }

    public function getViewData(): array
    {
        $c = $this->course();
        $lessons = $c->lessons()->with(['topics' => fn ($query) => $query->orderBy('sort'), 'quizzes' => fn ($query) => $query->orderBy('sort')])->orderBy('sort')->get();
        $quizzes = $c->quizzes()->withCount('questions')->orderBy('sort')->get();

        return [
            'sections' => $c->sections()->orderBy('sort')->get()->map(fn ($state) => [
                'model' => $state,
                'lessons' => $lessons->where('section_id', $state->id)->values(),
                'quizzes' => $quizzes->where('section_id', $state->id)->whereNull('lesson_id')->values(),
            ]),
            'loose' => $lessons->whereNull('section_id')->values(),
            'finalQuizzes' => $quizzes->whereNull('section_id')->whereNull('lesson_id')->values(),
            'questionCounts' => $quizzes->pluck('questions_count', 'id'),
            'stepCount' => $c->steps()->count(),
            'lessonUrl' => fn ($l) => LessonResource::getUrl('edit', ['record' => $l]),
            'quizUrl' => fn ($q) => QuizResource::getUrl('edit', ['record' => $q]),
        ];
    }

    protected function uniqueSlug(string $title, string $model): string
    {
        $base = Str::slug($title) ?: 'step';
        $slug = $base;
        $i = 2;
        $exists = fn ($state) => match ($model) {
            'lesson' => Lesson::where('course_id', $this->record->id)->where('slug', $state)->exists(),
            'topic' => Topic::whereIn('lesson_id', $this->record->lessons()->pluck('id'))->where('slug', $state)->exists(),
            'quiz' => Quiz::where('course_id', $this->record->id)->where('slug', $state)->exists(),
        };
        while ($exists($slug)) {
            $slug = $base.'-'.$i++;
        }

        return $slug;
    }

    protected function saved(string $msg): void
    {
        $this->record->unsetRelations();
        Notification::make()->title($msg)->success()->duration(1800)->send();
    }

    // ---- Sections -------------------------------------------------------
    public function addSection(): void
    {
        $title = trim($this->newSection);
        if ($title === '') {
            return;
        }
        $this->record->sections()->create(['title' => $title, 'sort' => ($this->record->sections()->max('sort') ?? 0) + 1]);
        $this->newSection = '';
        $this->saved('Section added');
    }

    public function renameSection(int $id, string $title): void
    {
        CourseSection::where('course_id', $this->record->id)->whereKey($id)->update(['title' => trim($title) ?: 'Untitled section']);
        $this->saved('Section renamed');
    }

    public function deleteSection(int $id): void
    {
        $section = CourseSection::where('course_id', $this->record->id)->findOrFail($id);
        $section->lessons()->update(['section_id' => null]);
        $section->quizzes()->update(['section_id' => null]);
        $section->delete();
        $this->saved('Section removed. Its lessons moved to “Unsectioned”.');
    }

    public function reorderSections(array $ids): void
    {
        foreach (array_values($ids) as $i => $id) {
            CourseSection::where('course_id', $this->record->id)->whereKey($id)->update(['sort' => $i + 1]);
        }
        $this->saved('Order saved');
    }

    // ---- Lessons --------------------------------------------------------
    public function addLesson(string $sectionKey): void
    {
        $title = trim($this->newLesson[$sectionKey] ?? '');
        if ($title === '') {
            return;
        }
        $sectionId = $sectionKey === 'none' ? null : (int) $sectionKey;
        $this->record->lessons()->create([
            'section_id' => $sectionId,
            'title' => $title,
            'slug' => $this->uniqueSlug($title, 'lesson'),
            'sort' => ($this->record->lessons()->max('sort') ?? 0) + 1,
        ]);
        $this->newLesson[$sectionKey] = '';
        $this->saved('Lesson added');
    }

    /** Called after a drag: the lesson list of a section, in its new order (handles moves between sections). */
    public function placeLessons(string $sectionKey, array $ids): void
    {
        $sectionId = $sectionKey === 'none' ? null : (int) $sectionKey;
        foreach (array_values($ids) as $i => $id) {
            Lesson::where('course_id', $this->record->id)->whereKey($id)->update(['section_id' => $sectionId, 'sort' => $i + 1]);
            Quiz::where('lesson_id', $id)->update(['section_id' => $sectionId]);
        }
        $this->saved('Curriculum updated');
    }

    public function renameLesson(int $id, string $title): void
    {
        Lesson::where('course_id', $this->record->id)->whereKey($id)->update(['title' => trim($title) ?: 'Untitled lesson']);
        $this->saved('Lesson renamed');
    }

    public function togglePreview(int $id): void
    {
        $l = Lesson::where('course_id', $this->record->id)->findOrFail($id);
        $l->update(['is_preview' => ! $l->is_preview]);
        $this->saved($l->is_preview ? 'Lesson is now a free preview' : 'Free preview removed');
    }

    public function deleteLesson(int $id): void
    {
        $l = Lesson::where('course_id', $this->record->id)->findOrFail($id);
        $l->topics()->delete();
        $l->quizzes()->update(['lesson_id' => null]);
        $l->delete();
        $this->saved('Lesson deleted');
    }

    // ---- Topics ---------------------------------------------------------
    public function addTopic(int $lessonId): void
    {
        $title = trim($this->newTopic[$lessonId] ?? '');
        $lesson = Lesson::where('course_id', $this->record->id)->findOrFail($lessonId);
        if ($title === '') {
            return;
        }
        $lesson->topics()->create(['title' => $title, 'slug' => $this->uniqueSlug($title, 'topic'), 'sort' => ($lesson->topics()->max('sort') ?? 0) + 1]);
        $this->newTopic[$lessonId] = '';
        $this->saved('Topic added');
    }

    public function reorderTopics(int $lessonId, array $ids): void
    {
        foreach (array_values($ids) as $i => $id) {
            Topic::where('lesson_id', $lessonId)->whereKey($id)->update(['sort' => $i + 1]);
        }
        $this->saved('Order saved');
    }

    public function renameTopic(int $id, string $title): void
    {
        Topic::whereIn('lesson_id', $this->record->lessons()->pluck('id'))->whereKey($id)->update(['title' => trim($title) ?: 'Untitled topic']);
        $this->saved('Topic renamed');
    }

    public function deleteTopic(int $id): void
    {
        Topic::whereIn('lesson_id', $this->record->lessons()->pluck('id'))->whereKey($id)->delete();
        $this->saved('Topic deleted');
    }

    // ---- Quizzes --------------------------------------------------------
    public function addQuiz(string $scope, ?int $id = null): void
    {
        $attrs = ['course_id' => $this->record->id, 'pass_percent' => 70, 'show_feedback' => true, 'required_for_completion' => true];
        $title = 'Knowledge check';
        if ($scope === 'lesson') {
            $lesson = Lesson::where('course_id', $this->record->id)->findOrFail($id);
            $attrs += ['lesson_id' => $lesson->id, 'section_id' => $lesson->section_id];
            $title = $lesson->title.' quiz';
        } elseif ($scope === 'section') {
            $attrs['section_id'] = $id;
            $title = 'Section assessment';
        } else {
            $title = 'Final assessment';
        }
        $quiz = Quiz::create($attrs + ['title' => $title, 'slug' => $this->uniqueSlug($title, 'quiz'), 'sort' => (Quiz::where('course_id', $this->record->id)->max('sort') ?? 0) + 1]);
        $this->redirect(QuizResource::getUrl('edit', ['record' => $quiz]));
    }

    public function deleteQuiz(int $id): void
    {
        $quiz = Quiz::where('course_id', $this->record->id)->findOrFail($id);
        $quiz->questions()->each(fn ($query) => $query->answers()->delete());
        $quiz->questions()->delete();
        $quiz->delete();
        $this->saved('Quiz deleted');
    }
}
