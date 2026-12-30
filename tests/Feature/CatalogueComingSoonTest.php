<?php

namespace Tests\Feature;

use App\Livewire\Catalogue;
use App\Models\Course;
use App\Models\CourseCategory;
use App\Models\Setting;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/** An empty category says "Coming Soon" until its first programme is published. */
class CatalogueComingSoonTest extends TestCase
{
    use RefreshDatabase;

    public function test_an_empty_category_shows_coming_soon_until_a_programme_is_published(): void
    {
        $cat = CourseCategory::create(['name' => 'Invented Research', 'slug' => 'invented-research']);
        $draft = Course::create(['title' => 'Invented Report', 'slug' => 'invented-report', 'category_id' => $cat->id, 'status' => 'draft', 'access_mode' => 'free', 'format' => 'online']);

        Livewire::test(Catalogue::class, ['initialCategory' => 'invented-research'])
            ->assertSee('Coming Soon')->assertDontSee('No programmes found');

        $draft->update(['status' => 'published', 'published_at' => now()]);
        Livewire::test(Catalogue::class, ['initialCategory' => 'invented-research'])
            ->assertDontSee('Coming Soon')->assertSee('Invented Report');

        // a search with no results in a category that has programmes is still "No programmes found"
        Livewire::test(Catalogue::class, ['initialCategory' => 'invented-research'])->set('q', 'nothing-matches-this')
            ->assertSee('No programmes found')->assertDontSee('Coming Soon');
    }

    public function test_the_wording_is_set_in_the_admin(): void
    {
        CourseCategory::create(['name' => 'Invented Empty', 'slug' => 'invented-empty']);
        Setting::put('coming_soon_title', 'Launching in 2027');
        Livewire::test(Catalogue::class, ['initialCategory' => 'invented-empty'])->assertSee('Launching in 2027');
    }
}
