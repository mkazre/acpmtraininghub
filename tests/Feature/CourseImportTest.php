<?php

namespace Tests\Feature;

use App\Filament\Pages\ImportCourses;
use App\Models\Course;
use App\Models\Question;
use App\Models\Quiz;
use App\Models\Setting;
use App\Models\User;
use App\Models\VideoFetch;
use App\Services\Bunny\Bunny;
use App\Services\Bunny\VideoFetcher;
use App\Services\CoursePack;
use App\Services\QuizGrader;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/** Course files, part marks, and videos Bunny fetches from another website, against stand-ins. */
class CourseImportTest extends TestCase
{
    use RefreshDatabase;

    private const PAGE = 'https://www.fh.co.za/cod/documents/das/watch/123-abcdef0123456789';

    private array $videos = [];

    private array $fetches = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutSeededProgrammes();
        Role::findOrCreate('admin', 'web');
        Http::preventStrayRequests();
        Http::fake(function ($request) {
            $url = $request->url();
            if ($url === self::PAGE) {
                return Http::response('<div class="mvp-playlist-item" data-type="video" data-path="https://www.fh.co.za/cod/documents/das/watch/stream/123/999/aaa"></div>', 200, ['Set-Cookie' => 'cod_watch=pass123; path=/; HttpOnly']);
            }
            if (str_ends_with(parse_url($url, PHP_URL_PATH), '/videos/fetch')) {
                $this->fetches[] = $request->data();
                $this->videos[] = ['guid' => 'guid-'.count($this->fetches), 'title' => $request->data()['title'], 'status' => 3, 'encodeProgress' => 40, 'dateUploaded' => now()->toIso8601String(), 'length' => 3600, 'availableResolutions' => '240p,360p,480p,720p,1080p'];

                return Http::response(['success' => true, 'statusCode' => 200]);
            }
            if (str_contains($url, '/resolutions/cleanup')) {
                return Http::response(['success' => true]);
            }
            if (str_contains($url, '/videos?')) {
                return Http::response(['totalItems' => count($this->videos), 'items' => $this->videos]);
            }

            return Http::response('', 404);
        });
    }

    private function pack(array $override = []): string
    {
        $course = array_replace([
            'title' => '99th Test Conversation', 'slug' => '99th-test-conversation', 'summary' => 'Invented topic', 'description' => '<p>Invented</p>',
            'category' => 'Construction Industry Conversations', 'format' => 'conversation', 'cpd_credits' => 3, 'access_mode' => 'buy', 'price_cents' => 70000,
            'lesson' => ['title' => 'Course Content - 99th', 'body' => '<p>Watch</p>'],
            'video_url' => self::PAGE, 'publish_when_ready' => true,
            'quiz' => ['title' => 'Quiz - 99th', 'pass_percent' => 70, 'partial_credit' => true, 'questions' => [
                ['type' => 'true_false', 'points' => 1, 'prompt' => 'The sky is green.', 'answers' => [['text' => 'True', 'correct' => false], ['text' => 'False', 'correct' => true]]],
                ['type' => 'multiple', 'points' => 4, 'prompt' => 'Pick the even numbers.', 'answers' => [['text' => '2', 'correct' => true], ['text' => '4', 'correct' => true], ['text' => '6', 'correct' => true], ['text' => '8', 'correct' => true], ['text' => '3', 'correct' => false]]],
            ]],
        ], $override);
        $path = tempnam(sys_get_temp_dir(), 'pack');
        file_put_contents($path, json_encode(['format' => 'acpm-course-pack', 'version' => 1, 'courses' => [$course]]));

        return $path;
    }

    private function connect(): void
    {
        Setting::put('bunny_library_id', '55');
        Bunny::storeSecret('bunny_stream_key', 'stream-key');
        Bunny::refresh();
    }

    public function test_a_check_saves_nothing_and_an_import_adds_a_draft_course_with_its_quiz(): void
    {
        $pack = app(CoursePack::class);
        $rows = $pack->run($this->pack(), true);
        $this->assertSame('Will be added', $rows[0]['outcome']);
        $this->assertSame(0, Course::count());

        $pack->run($this->pack(), false);
        $course = Course::where('slug', '99th-test-conversation')->firstOrFail();
        $this->assertSame('draft', $course->status);
        $this->assertSame(70000, (int) $course->price_cents);
        $quiz = Quiz::where('course_id', $course->id)->firstOrFail();
        $this->assertTrue($quiz->partial_credit);
        $this->assertSame(70, (int) $quiz->pass_percent);
        $this->assertSame(2, $quiz->questions()->count());
        $this->assertSame(1, VideoFetch::where('status', 'waiting')->count());

        $this->assertSame('Already there, left as it is', $pack->run($this->pack(), false)[0]['outcome']);
        $this->assertSame(1, Course::count());
    }

    public function test_a_question_without_a_right_answer_stops_the_import(): void
    {
        $this->expectExceptionMessage('no right answer');
        app(CoursePack::class)->run($this->pack(['quiz' => ['title' => 'Q', 'questions' => [['type' => 'single', 'prompt' => 'x', 'answers' => [['text' => 'a', 'correct' => false]]]]]]), true);
    }

    public function test_part_marks_take_off_a_share_for_each_wrong_answer(): void
    {
        app(CoursePack::class)->run($this->pack(), false);
        $q = Question::where('type', 'multiple')->with('answers', 'quiz')->firstOrFail();
        $id = fn ($t) => $q->answers->firstWhere('text', $t)->id;
        $grader = app(QuizGrader::class);

        $this->assertSame([true, 4.0, false], $grader->grade($q, [$id('2'), $id('4'), $id('6'), $id('8')]));
        $this->assertSame([false, 3.0, false], $grader->grade($q, [$id('2'), $id('4'), $id('6')]));
        $this->assertSame([false, 2.0, false], $grader->grade($q, [$id('2'), $id('4'), $id('6'), $id('3')]));
        $this->assertSame([false, 0.0, false], $grader->grade($q, [$id('3')]));

        $q->quiz->update(['partial_credit' => false]);
        $q->load('quiz');
        $this->assertSame(0, (int) $grader->grade($q, [$id('2'), $id('4'), $id('6')])[1]);
    }

    public function test_bunny_fetches_the_video_with_the_pass_and_the_lesson_gets_it_once_ready(): void
    {
        $this->connect();
        app(CoursePack::class)->run($this->pack(), false);
        $fetcher = app(VideoFetcher::class);

        $fetcher->tick();
        $fetch = VideoFetch::firstOrFail();
        $this->assertSame('sent', $fetch->status);
        $this->assertSame('https://www.fh.co.za/cod/documents/das/watch/stream/123/999/aaa', $this->fetches[0]['url']);
        $this->assertSame('cod_watch=pass123', $this->fetches[0]['headers']['Cookie']);
        $this->assertSame('99th Test Conversation', $this->fetches[0]['title']);

        $fetcher->tick(); // still being prepared
        $this->assertSame('sent', $fetch->fresh()->status);
        $this->assertNull($fetch->lesson->fresh()->video_url);

        $this->videos[0]['status'] = 4;
        $fetcher->tick();
        $this->assertSame('done', $fetch->fresh()->status);
        $this->assertStringEndsWith('/embed/55/guid-1', $fetch->lesson->fresh()->video_url);
        $this->assertSame('published', $fetch->lesson->course->fresh()->status);
        Http::assertSent(fn ($r) => str_contains($r->url(), '/videos/guid-1/resolutions/cleanup') && str_contains(urldecode($r->url()), '1080p'));
    }

    public function test_a_course_with_several_lessons_is_published_only_when_every_video_is_in(): void
    {
        $this->connect();
        $quiz = fn ($t) => ['title' => $t, 'pass_percent' => 70, 'questions' => [['type' => 'true_false', 'prompt' => 'Water is wet.', 'answers' => [['text' => 'True', 'correct' => true], ['text' => 'False', 'correct' => false]]]]];
        app(CoursePack::class)->run($this->pack([
            'lesson' => null, 'video_url' => null, 'quiz' => null,
            'lessons' => [
                ['title' => 'Part one', 'video_url' => self::PAGE, 'quiz' => $quiz('Quiz one')],
                ['title' => 'Part two', 'video_url' => self::PAGE, 'quiz' => $quiz('Quiz two')],
            ],
        ]), false);
        $course = Course::firstOrFail();
        $lessons = $course->lessons()->orderBy('sort')->get();
        $this->assertSame(['Part one', 'Part two'], $lessons->pluck('title')->all());
        $this->assertSame([$lessons[0]->id, $lessons[1]->id], Quiz::orderBy('sort')->pluck('lesson_id')->all());
        $this->assertSame(['Part one', 'Quiz one', 'Part two', 'Quiz two'], $course->steps()->pluck('title')->all()); // learners see each quiz after its lesson

        $fetcher = app(VideoFetcher::class);
        $fetcher->tick();
        $this->assertSame(['99th Test Conversation: Part one', '99th Test Conversation: Part two'], array_column($this->fetches, 'title'));

        $this->videos[0]['status'] = 4;
        $fetcher->tick();
        $this->assertNotNull($lessons[0]->fresh()->video_url);
        $this->assertSame('draft', $course->fresh()->status); // part two is still being prepared

        $this->videos[1]['status'] = 4;
        $fetcher->tick();
        $this->assertNotNull($lessons[1]->fresh()->video_url);
        $this->assertSame('published', $course->fresh()->status);
    }

    public function test_a_course_that_should_wait_stays_a_draft(): void
    {
        $this->connect();
        app(CoursePack::class)->run($this->pack(['publish_when_ready' => false]), false);
        app(VideoFetcher::class)->tick();
        $this->videos[0]['status'] = 4;
        app(VideoFetcher::class)->tick();
        $this->assertSame('draft', Course::firstOrFail()->status);
        $this->assertNotNull(Course::firstOrFail()->lessons()->first()->video_url);
    }

    public function test_only_admins_open_the_page_and_the_file_is_deleted_after_importing(): void
    {
        $this->get('/admin/import-courses')->assertRedirect();
        $this->actingAs(User::factory()->create())->get('/admin/import-courses')->assertForbidden();

        \Storage::fake('local');
        $admin = User::factory()->create()->assignRole('admin');
        $this->actingAs($admin)->get('/admin/import-courses')->assertOk()->assertSee('Course file');

        $file = UploadedFile::fake()->createWithContent('cic.json', file_get_contents($this->pack()));
        Livewire::actingAs($admin)->test(ImportCourses::class)
            ->fillForm(['file' => $file])->call('check')->assertHasNoFormErrors()->assertSet('checked', true)->assertSee('Will be added')
            ->call('import')->assertNotified('Imported')->assertSee('Videos Bunny is fetching');
        $this->assertSame(1, Course::count());
        $this->assertSame([], \Storage::disk('local')->allFiles(CoursePack::FOLDER));
    }
}
