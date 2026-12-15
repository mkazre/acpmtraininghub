<?php

namespace App\Models\Concerns;

use App\Models\Course;
use App\Models\CourseCategory;
use Illuminate\Database\Eloquent\Builder;

/**
 * Which programmes a token batch or an access grant covers:
 * every programme, those in chosen categories, or a chosen list.
 */
trait CoversCourses
{
    public function initializeCoversCourses(): void
    {
        $this->mergeCasts(['course_ids' => 'array', 'category_ids' => 'array', 'include_closed' => 'boolean']);
    }

    /** Programmes that can be opened now. Free ones are left out: nobody needs a token for those. */
    public function coveredCourses(): Builder
    {
        $query = Course::published()->where('access_mode', '!=', 'open')
            ->where(fn ($q) => $q->where('access_mode', 'closed')->orWhere(fn ($q) => $q->where('access_mode', '!=', 'free')->where('price_cents', '>', 0)));

        if ($this->scope === 'courses') {
            return $query->whereIn('id', $this->course_ids ?: [0]);
        }
        if (! $this->include_closed) {
            $query->where('access_mode', '!=', 'closed');
        }
        if ($this->scope === 'category') {
            return $query->whereIn('category_id', $this->category_ids ?: [0]);
        }

        // "Any 5 programmes" should not mean five bundles of ten; a bundle must be chosen on purpose
        return $this->quantity === null ? $query : $query->where('format', '!=', 'bundle');
    }

    public function covers(Course $course): bool
    {
        return $this->coveredCourses()->whereKey($course->id)->exists();
    }

    public function getCoverageLabelAttribute(): string
    {
        return match ($this->scope) {
            'courses' => count($this->course_ids ?? []) === 1
                ? (string) Course::withTrashed()->whereKey($this->course_ids)->value('title')
                : 'a list of '.count($this->course_ids ?? []).' programmes',
            'category' => CourseCategory::whereIn('id', $this->category_ids ?? [])->pluck('name')->implode(', '),
            default => 'any programme',
        };
    }
}
