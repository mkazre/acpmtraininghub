<?php

namespace App\Models\Concerns;

use App\Models\Lesson;
use App\Models\Quiz;
use App\Models\Topic;

trait IsCourseStep
{
    public function stepType(): string
    {
        return match (static::class) {
            Lesson::class => 'lesson',
            Topic::class => 'topic',
            Quiz::class => 'quiz',
        };
    }

    public function stepKey(): string
    {
        return $this->stepType().':'.$this->id;
    }

    public function stepUrl(): string
    {
        $course = $this->getCourse();

        return match ($this->stepType()) {
            'lesson' => route('lessons.show', [$course, $this]),
            'topic' => route('topics.show', [$course, $this->lesson, $this]),
            'quiz' => route('quizzes.show', [$course, $this]),
        };
    }

    public function stepIcon(): string
    {
        return match ($this->stepType()) {
            'quiz' => 'quiz',
            'topic' => 'topic',
            default => $this->video_url ? 'video' : 'text',
        };
    }
}
