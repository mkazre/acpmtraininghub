<?php

namespace App\Livewire\Concerns;

use App\Models\Lesson;
use App\Models\Quiz;
use App\Models\Topic;
use Illuminate\Database\Eloquent\Model;

trait ResolvesStep
{
    public string $type;

    public int $id;

    protected function step(): Model
    {
        return match ($this->type) {
            'lesson' => Lesson::with('course')->findOrFail($this->id),
            'topic' => Topic::with('lesson.course')->findOrFail($this->id),
            'quiz' => Quiz::with('course')->findOrFail($this->id),
        };
    }

    protected function stepClass(): string
    {
        return match ($this->type) {
            'lesson' => Lesson::class,
            'topic' => Topic::class,
            'quiz' => Quiz::class,
        };
    }
}
