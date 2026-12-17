<?php

namespace Tests\Feature;

use App\Models\Course;
use App\Models\Lesson;
use App\Models\User;
use App\Services\EnrolmentService;
use App\Services\MaterialPages;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class ViewOnlyMaterialsTest extends TestCase
{
    use RefreshDatabase;

    private const PATH = 'materials/phpunit-view-only.pdf';

    private Course $course;

    private Lesson $lesson;

    protected function setUp(): void
    {
        parent::setUp();
        foreach (['admin', 'editor', 'facilitator'] as $role) {
            Role::findOrCreate($role, 'web');
        }
        Storage::disk('local')->put(self::PATH, '%PDF-1.4 secret');
        $this->course = Course::create(['title' => 'Test', 'slug' => 'test', 'status' => 'published', 'access_mode' => 'closed']);
        $this->lesson = Lesson::create(['course_id' => $this->course->id, 'title' => 'One', 'slug' => 'one', 'materials' => [
            ['name' => 'Slides', 'path' => self::PATH, 'view_only' => true],
        ]]);
    }

    protected function tearDown(): void
    {
        Storage::disk('local')->delete(self::PATH);
        File::deleteDirectory(app(MaterialPages::class)->dir(self::PATH));
        parent::tearDown();
    }

    private function learner(string $email): User
    {
        $user = User::factory()->create(['email' => $email]);
        app(EnrolmentService::class)->enrol($user, $this->course);

        return $user;
    }

    private function link(string $route, User $user, array $extra = []): string
    {
        return URL::temporarySignedRoute($route, now()->addHour(), ['type' => 'lesson', 'id' => $this->lesson->id, 'index' => 0] + $extra
            + ['u' => $user->id, 'k' => MaterialPages::key(self::PATH)]);
    }

    private function prepare(): void
    {
        $admin = User::factory()->create()->assignRole('admin');
        $key = MaterialPages::key(self::PATH);
        $this->actingAs($admin)->postJson('/admin/material-pages/next', ['owner' => 'a'])->assertJson(['key' => $key, 'ext' => 'pdf']);
        $this->postJson('/admin/material-pages/next', ['owner' => 'b'])->assertJson(['key' => null]); // already claimed
        $this->post("/admin/material-pages/$key/pages/1", ['owner' => 'a', 'image' => UploadedFile::fake()->image('1.jpg', 800, 600)])->assertOk();
        $this->postJson("/admin/material-pages/$key/finish", ['pages' => 1])->assertOk();
        $this->postJson('/admin/material-pages/next', ['owner' => 'a'])->assertJson(['key' => null]);
    }

    public function test_the_original_file_cannot_be_downloaded(): void
    {
        $user = $this->learner('a@example.test');
        $url = URL::temporarySignedRoute('materials.download', now()->addHour(), ['type' => 'lesson', 'id' => $this->lesson->id, 'index' => 0]);
        $this->actingAs($user)->get($url)->assertForbidden();

        $this->lesson->update(['materials' => [['name' => 'Slides', 'path' => self::PATH]]]);
        $this->actingAs($user)->get($url)->assertOk();
    }

    public function test_the_lesson_offers_viewing_and_no_download(): void
    {
        $this->actingAs($this->learner('a@example.test'))->get($this->lesson->stepUrl())->assertOk()
            ->assertSee('READ ONLINE')->assertSee('View online')->assertDontSee('>Download<', false);
    }

    public function test_an_enrolled_learner_reads_stamped_pages(): void
    {
        $this->prepare();
        $user = $this->learner('a@example.test');
        $this->actingAs($user)->withHeader('X-Flipbook', '1');

        $page = $this->get($this->link('materials.view', $user))->assertOk()->assertJson(['status' => 'ready', 'width' => 800])->json('pages.0');
        $body = $this->get($page)->assertOk()->assertHeader('Content-Type', 'image/jpeg')->getContent();
        $this->assertNotSame(Storage::disk('local')->get(app(MaterialPages::class)->pageFile(self::PATH, 1)), $body);
    }

    public function test_pages_are_refused_to_everyone_else(): void
    {
        $this->prepare();
        $user = $this->learner('a@example.test');
        $link = $this->link('materials.page', $user, ['page' => 1]);

        $this->actingAs($user)->get($link)->assertForbidden(); // opened as a plain link
        $this->withHeader('X-Flipbook', '1');
        $this->get(str_replace('pages/1', 'pages/2', $link))->assertForbidden(); // altered
        $this->actingAs($this->learner('b@example.test'))->get($link)->assertForbidden(); // shared with another learner
        $stranger = User::factory()->create();
        $this->actingAs($stranger)->get($this->link('materials.page', $stranger, ['page' => 1]))->assertForbidden(); // not enrolled
    }

    public function test_only_staff_can_prepare_pages(): void
    {
        $key = MaterialPages::key(self::PATH);
        $this->actingAs($this->learner('a@example.test'))->get("/admin/material-pages/$key/source")->assertForbidden();
        $this->postJson('/admin/material-pages/next', ['owner' => 'a'])->assertForbidden();
    }
}
