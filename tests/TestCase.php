<?php

namespace Tests;

use App\Models\Course;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    /** Removes the programmes the migrations add (such as the Candidate Mentorship Hour), for tests that count programmes from zero. */
    protected function withoutSeededProgrammes(): void
    {
        Course::withTrashed()->get()->each(function (Course $course) {
            $course->liveSessions()->delete();
            $course->forceDelete();
        });
    }
}
