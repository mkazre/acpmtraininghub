<?php

namespace Tests\Feature;

use App\Filament\Resources\Courses\Pages\EditCourse;
use App\Filament\Resources\Courses\Pages\ListCourses;
use App\Livewire\Catalogue;
use App\Models\Course;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/** The order of programmes set in the admin panel, and the order of a bundle's programmes. */
class CourseOrderTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutSeededProgrammes();
    }

    private function course(string $title, array $extra = []): Course
    {
        return Course::create($extra + ['title' => $title, 'slug' => str($title)->slug(), 'status' => 'published', 'published_at' => now(), 'access_mode' => 'buy', 'price_cents' => 50000, 'format' => 'online']);
    }

    private function admin(): User
    {
        Role::findOrCreate('admin', 'web');

        return User::factory()->create()->assignRole('admin');
    }

    public function test_a_new_programme_goes_to_the_end(): void
    {
        $a = $this->course('Alpha');
        $b = $this->course('Bravo');
        $this->assertGreaterThan($a->sort, $b->sort);
        $this->assertSame(1, $this->course('Given', ['sort' => 1])->sort);
    }

    public function test_dragging_in_the_admin_list_sets_the_order_learners_see(): void
    {
        $a = $this->course('Alpha', ['published_at' => now()->subDays(3)]);
        $b = $this->course('Bravo', ['published_at' => now()->subDays(2)]);
        $c = $this->course('Charlie', ['published_at' => now()->subDay()]);

        Livewire::actingAs($this->admin())->test(ListCourses::class)
            ->assertSee('Change the order')
            ->call('reorderTable', [(string) $c->id, (string) $a->id, (string) $b->id]);
        $this->assertSame(['Charlie', 'Alpha', 'Bravo'], Course::orderBy('sort')->pluck('title')->all());

        Livewire::test(Catalogue::class)->assertSeeInOrder(['Charlie', 'Alpha', 'Bravo']);
        Livewire::test(Catalogue::class)->set('sort', 'newest')->assertSeeInOrder(['Charlie', 'Bravo', 'Alpha']);
        Livewire::test(Catalogue::class)->set('sort', 'title')->assertSeeInOrder(['Alpha', 'Bravo', 'Charlie']);

        $grid = fn (string $sort) => view('dynamic.course-grid', ['attrs' => ['sort' => $sort, 'limit' => 6]])->render();
        $this->assertMatchesRegularExpression('/Charlie.*Alpha.*Bravo/s', $grid('order'));
        $c->update(['is_featured' => false]);
        $a->update(['is_featured' => true]);
        $this->assertMatchesRegularExpression('/Alpha.*Charlie.*Bravo/s', $grid('featured')); // featured first, then the set order
    }

    public function test_a_bundle_lists_its_programmes_in_the_order_they_were_picked(): void
    {
        $a = $this->course('Alpha');
        $b = $this->course('Bravo');
        $c = $this->course('Charlie');
        $series = $this->course('The Series', ['format' => 'bundle']);

        $this->actingAs($this->admin());
        Livewire::test(EditCourse::class, ['record' => $series->id])->assertOk()
            ->fillForm(['bundle_items' => [['course_id' => $c->id, 'label' => 'Topic C'], ['course_id' => $a->id, 'label' => null], ['course_id' => $b->id, 'label' => 'Topic B']]])->call('save')->assertHasNoFormErrors();
        $this->assertSame(['Charlie', 'Alpha', 'Bravo'], $series->fresh()->bundledCourses->pluck('title')->all());
        $this->assertSame(['Topic C', null, 'Topic B'], $series->fresh()->bundledCourses->pluck('pivot.label')->all());

        // a bundle cannot be published while one of its programmes is a draft
        $a->update(['status' => 'draft']);
        Livewire::test(EditCourse::class, ['record' => $series->id])->fillForm(['status' => 'published'])->call('save')->assertHasFormErrors(['status']);
        $a->update(['status' => 'published']);

        $this->get(route('courses.show', $series))->assertOk()->assertSeeInOrder(['Programmes in this bundle', 'Charlie', 'Alpha', 'Bravo']);
    }
}
