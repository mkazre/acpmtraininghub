<?php

namespace Tests\Feature;

use App\Filament\Pages\BunnyStorage;
use App\Filament\Pages\Settings;
use App\Filament\Pages\Videos;
use App\Filament\Resources\Lessons\Pages\EditLesson;
use App\Models\Asset;
use App\Models\Course;
use App\Models\Lesson;
use App\Models\Setting;
use App\Models\StoredFile;
use App\Models\User;
use App\Services\Bunny\Bunny;
use App\Services\Bunny\FileMover;
use App\Services\Bunny\LocalCopy;
use App\Services\Bunny\VideoLibrary;
use App\Services\EnrolmentService;
use App\Services\MaterialPages;
use App\Support\Media;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Livewire\Livewire;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/** Files and videos at Bunny, against a stand-in that keeps them in memory. */
class BunnyTest extends TestCase
{
    use RefreshDatabase;

    /** "zone/path" => contents */
    private array $bunny = [];

    private bool $down = false;

    private array $videos = [];

    private array $calls = [];

    private string $root;

    protected function setUp(): void
    {
        parent::setUp();
        foreach (['admin', 'editor', 'facilitator'] as $role) {
            Role::findOrCreate($role, 'web');
        }
        $this->root = sys_get_temp_dir().'/acpm-bunny-'.uniqid();
        config(['filesystems.disks.local.root' => $this->root.'/private', 'filesystems.disks.public.root' => $this->root.'/public']);
        Bunny::refresh();
        Http::preventStrayRequests();
        Http::fake(fn ($request) => $this->answer($request));
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->root);
        parent::tearDown();
        Storage::forgetDisk(['local', 'public']);
    }

    private function answer($r)
    {
        $url = parse_url($r->url());
        $this->calls[] = $r->method().' '.$r->url();
        if ($this->down) {
            return Http::response('', 503);
        }
        if ($url['host'] === 'acpm-media.b-cdn.net') {
            return isset($this->bunny[$k = 'acpm-public/'.ltrim(rawurldecode($url['path']), '/')]) ? Http::response($this->bunny[$k]) : Http::response('', 404);
        }
        if ($url['host'] === 'video.bunnycdn.com') {
            if ($r->header('AccessKey')[0] !== 'stream-key') {
                return Http::response('', 401);
            }
            if ($r->method() === 'POST' && str_ends_with($url['path'], '/videos')) {
                return Http::response(['guid' => 'abc-123', 'title' => $r['title']]);
            }

            return Http::response(['totalItems' => count($this->videos), 'items' => $this->videos, 'success' => true]);
        }
        $this->assertSame('jh.storage.bunnycdn.com', $url['host']);
        if (! in_array($r->header('AccessKey')[0], ['private-pass', 'public-pass'])) {
            return Http::response('', 401);
        }
        $key = ltrim(rawurldecode($url['path']), '/');
        if ($r->method() === 'PUT') {
            $body = $r->body();
            if ($r->header('Checksum')[0] !== strtoupper(hash('sha256', $body))) {
                return Http::response('', 400);
            }
            $this->bunny[$key] = $body;

            return Http::response('', 201);
        }
        if ($r->method() === 'DELETE') {
            $this->bunny = array_filter($this->bunny, fn ($k) => $k !== $key && ! (str_ends_with($key, '/') && str_starts_with($k, $key)), ARRAY_FILTER_USE_KEY);

            return Http::response('', 200);
        }
        if (str_ends_with($key, '/')) {
            return Http::response(collect($this->bunny)->filter(fn ($v, $k) => dirname($k).'/' === $key)->map(fn ($v, $k) => ['ObjectName' => basename($k), 'Length' => strlen($v), 'IsDirectory' => false])->values()->all());
        }

        return isset($this->bunny[$key]) ? Http::response($this->bunny[$key]) : Http::response('', 404);
    }

    private function connect(bool $on = true): void
    {
        foreach (['bunny_private_zone' => 'acpm-private', 'bunny_private_host' => 'jh.storage.bunnycdn.com', 'bunny_public_zone' => 'acpm-public', 'bunny_public_host' => 'jh.storage.bunnycdn.com', 'bunny_cdn_host' => 'acpm-media.b-cdn.net', 'bunny_library_id' => '55', 'bunny_on' => $on] as $k => $v) {
            Setting::put($k, $v);
        }
        foreach (['bunny_private_password' => 'private-pass', 'bunny_public_password' => 'public-pass', 'bunny_stream_key' => 'stream-key', 'bunny_stream_token_key' => 'token-key'] as $k => $v) {
            Bunny::storeSecret($k, $v);
        }
        Bunny::refresh();
    }

    private function admin(): User
    {
        return User::factory()->create()->assignRole('admin');
    }

    public function test_without_bunny_files_stay_on_the_hosting(): void
    {
        Storage::disk('local')->put('materials/a.pdf', 'A');
        $this->assertFileExists($this->root.'/private/materials/a.pdf');
        $this->assertSame([], $this->calls);
    }

    public function test_new_files_go_to_bunny_and_work_as_before(): void
    {
        $this->connect();
        $disk = Storage::disk('local');
        $disk->put('materials/My file é.pdf', 'SECRET');
        $this->assertSame('SECRET', $this->bunny['acpm-private/materials/My file é.pdf']);
        $this->assertFileDoesNotExist($this->root.'/private/materials/My file é.pdf');

        $calls = count($this->calls);
        $this->assertTrue($disk->exists('materials/My file é.pdf'));
        $this->assertSame([6, 'application/pdf'], [$disk->size('materials/My file é.pdf'), $disk->mimeType('materials/My file é.pdf')]);
        $this->assertSame(['materials/My file é.pdf'], $disk->files('materials'));
        $this->assertSame(['materials'], $disk->directories());
        $this->assertCount($calls, $this->calls, 'none of this asks Bunny');

        $this->assertSame('SECRET', $disk->get('materials/My file é.pdf'));
        $this->assertSame('SECRET', file_get_contents(LocalCopy::path('local', 'materials/My file é.pdf')));
        $disk->copy('materials/My file é.pdf', 'materials/b.pdf');
        $disk->move('materials/b.pdf', 'other/c.pdf');
        $this->assertSame('SECRET', $disk->get('other/c.pdf'));
        $this->assertFalse($disk->exists('materials/b.pdf'));
        $disk->deleteDirectory('materials');
        $this->assertSame(['acpm-private/other/c.pdf'], array_keys($this->bunny));
        $this->assertSame(1, StoredFile::count());

        // Working files never leave the hosting, and a missing file stays missing
        $disk->put('imports/list.csv', 'x');
        $disk->put('material-pages/k/meta.json', '{}');
        $this->assertFileExists($this->root.'/private/imports/list.csv');
        $this->assertFileExists($this->root.'/private/material-pages/k/meta.json');
        $this->assertNull($disk->get('materials/none.pdf'));
    }

    public function test_public_files_have_a_bunny_address_and_old_links_still_work(): void
    {
        $this->connect();
        Storage::disk('public')->put('courses/a b.jpg', 'IMG');
        $this->assertSame('https://acpm-media.b-cdn.net/courses/a%20b.jpg', Media::url('courses/a b.jpg'));
        $this->get('/storage/courses/a%20b.jpg')->assertRedirect('https://acpm-media.b-cdn.net/courses/a%20b.jpg');
        $this->get('/storage/courses/none.jpg')->assertNotFound();
        $this->get('/admin/files/courses/a%20b.jpg')->assertRedirect(); // log in first
        $this->actingAs($this->admin())->get('/admin/files/courses/a%20b.jpg')->assertOk()->assertStreamedContent('IMG');

        // Private files have no public address, also not through the old one
        Storage::disk('local')->put('invoices/1.pdf', 'PDF');
        $this->get('/storage/invoices/1.pdf')->assertNotFound();
        $this->get('/private-files/invoices/1.pdf')->assertForbidden();
        $this->get(Storage::disk('local')->temporaryUrl('invoices/1.pdf', now()->addMinute()))->assertOk()->assertStreamedContent('PDF');
    }

    public function test_when_bunny_is_down_nothing_is_lost(): void
    {
        $this->connect();
        Setting::put('bunny_moved_at', now()->toIso8601String());
        Setting::put('bunny_freed_at', now()->toIso8601String());
        Storage::disk('local')->put('materials/gone.pdf', 'G');
        $this->down = true;
        Storage::disk('local')->put('materials/late.pdf', 'LATE');
        $this->assertFileExists($this->root.'/private/materials/late.pdf');
        $this->assertSame('LATE', Storage::disk('local')->get('materials/late.pdf'));
        Storage::disk('local')->delete('materials/gone.pdf');
        $this->assertFalse(Storage::disk('local')->exists('materials/gone.pdf'));

        $this->down = false;
        Cache::forget('bunny:down');
        app(FileMover::class)->tidy();
        $this->assertSame(['acpm-private/materials/late.pdf'], array_keys($this->bunny));
        $this->assertFileDoesNotExist($this->root.'/private/materials/late.pdf');
        $this->assertSame('LATE', Storage::disk('local')->get('materials/late.pdf'));
    }

    public function test_existing_files_are_copied_checked_and_only_then_removed(): void
    {
        foreach (['materials/one.pdf', 'certificates/two.pdf', 'imports/stay.csv', config('app.name').'/2026-01-01.zip', 'material-pages/k/meta.json', 'material-pages/k/1.jpg'] as $f) {
            Storage::disk('local')->put($f, $f);
        }
        Storage::disk('public')->put('avatars/me.png', 'me');
        $this->connect();
        $this->actingAs($this->admin());

        $page = Livewire::test(BunnyStorage::class)->assertOk()->assertSee('Move existing files');
        $this->assertSame(4, $page->instance()->overview()['waiting']);
        $this->assertSame(1, $page->instance()->overview()['old']);
        $this->assertSame([4, 0], [($r = $page->instance()->step('copy'))['done'], $r['left']]);
        $this->assertCount(4, $this->bunny);
        $this->assertFileExists($this->root.'/private/materials/one.pdf', 'the originals are still here');

        $this->bunny['acpm-private/certificates/two.pdf'] = 'damaged'; // a different size at Bunny
        $page->instance()->step('free');
        $this->assertFileDoesNotExist($this->root.'/private/materials/one.pdf');
        $this->assertFileDoesNotExist($this->root.'/public/avatars/me.png');
        $this->assertFileExists($this->root.'/private/certificates/two.pdf');
        $this->assertFileExists($this->root.'/private/imports/stay.csv');
        $this->assertSame('materials/one.pdf', Storage::disk('local')->get('materials/one.pdf'));

        $this->assertSame(1, $page->instance()->step('copy')['done'], 'the damaged one is sent again');
        $this->assertSame(0, $page->instance()->step('free')['left']);
        $this->assertSame('certificates/two.pdf', Storage::disk('local')->get('certificates/two.pdf'));
    }

    public function test_learners_still_get_their_files_and_only_theirs(): void
    {
        $this->connect();
        Storage::disk('local')->put('materials/notes.txt', 'NOTES');
        $course = Course::create(['title' => 'Test', 'slug' => 'test', 'status' => 'published', 'access_mode' => 'closed']);
        $lesson = Lesson::create(['course_id' => $course->id, 'title' => 'One', 'slug' => 'one', 'assignment_enabled' => true, 'materials' => [['name' => 'Notes.txt', 'path' => 'materials/notes.txt']], 'video_url' => VideoLibrary::link('abc-123')]);
        $user = User::factory()->create();
        app(EnrolmentService::class)->enrol($user, $course);
        $url = URL::temporarySignedRoute('materials.download', now()->addHour(), ['type' => 'lesson', 'id' => $lesson->id, 'index' => 0]);
        $this->actingAs($user)->get($url)->assertOk()->assertStreamedContent('NOTES');
        $this->get($lesson->stepUrl())->assertOk()->assertSee('embed/55/abc-123')->assertSee('token=');

        $this->post(route('assignments.upload', $lesson), ['file' => UploadedFile::fake()->createWithContent('work.txt', 'my work')])->assertSessionHasNoErrors();
        $path = $lesson->assignments()->first()->file_path;
        $this->assertSame('my work', $this->bunny['acpm-private/'.$path]);
        $this->get(route('assignments.file', $lesson->assignments()->first()))->assertOk()->assertStreamedContent('my work');
        $this->actingAs(User::factory()->create())->get($url)->assertForbidden();
    }

    public function test_view_only_pages_are_read_from_bunny(): void
    {
        $this->connect();
        $pages = app(MaterialPages::class);
        $disk = Storage::disk('local');
        foreach ([1, 2] as $n) {
            $disk->putFileAs('material-pages/'.MaterialPages::key('materials/x.pdf'), UploadedFile::fake()->image('p.jpg', 600, 400), $n.'.jpg');
        }
        $this->assertSame(2, $pages->storedPages('materials/x.pdf'));
        $this->assertFileDoesNotExist($disk->path($pages->pageFile('materials/x.pdf', 1)));
        $this->assertSame([600, 400], array_slice(getimagesizefromstring($pages->stampedPage('materials/x.pdf', 1, User::factory()->create())), 0, 2));
    }

    public function test_the_media_library_works_at_bunny(): void
    {
        $this->connect();
        $asset = Asset::create(['title' => 'Pic']);
        $asset->addMedia(UploadedFile::fake()->image('pic one.jpg', 800, 600))->toMediaCollection('file', 'public');
        $this->assertStringStartsWith('https://acpm-media.b-cdn.net/', $asset->refresh()->url);
        $this->assertGreaterThanOrEqual(2, count($this->bunny), 'the image and its smaller versions');
        $this->get('/storage/'.array_key_first(array_flip(array_map(fn ($k) => substr($k, 12), array_keys($this->bunny)))))->assertRedirect();
        $asset->delete();
        $this->assertSame([], $this->bunny);
    }

    public function test_the_settings_are_tested_and_keys_are_never_shown(): void
    {
        $this->actingAs($this->admin());
        $fill = ['bunny_private_zone' => 'acpm-private', 'bunny_private_password' => 'wrong', 'bunny_public_zone' => 'acpm-public', 'bunny_public_password' => 'public-pass', 'bunny_cdn_host' => 'https://acpm-media.b-cdn.net/', 'bunny_library_id' => '55', 'bunny_stream_key' => 'stream-key', 'bunny_stream_token_key' => 'token-key', 'bunny_on' => true];
        Livewire::test(BunnyStorage::class)->assertOk()->fillForm($fill)->call('save')->assertHasNoFormErrors()->assertNotified('Saved, but not switched on');
        $this->assertFalse(Bunny::on());
        $page = Livewire::test(BunnyStorage::class)->fillForm(['bunny_private_password' => 'private-pass', 'bunny_on' => true])->call('save')->assertHasNoFormErrors()->assertNotified('Saved');
        $this->assertTrue(Bunny::on());
        $this->assertSame([], $this->bunny, 'the test files are removed');
        $this->assertStringNotContainsString('private-pass', $page->html());
        $this->assertStringNotContainsString('private-pass', (string) json_encode(Setting::pluck('value', 'key')));
        Livewire::test(BunnyStorage::class)->call('test')->assertNotified('Bunny is connected');

        Storage::disk('local')->put('materials/a.pdf', 'A');
        Livewire::test(BunnyStorage::class)->fillForm(['bunny_private_zone' => 'another-zone'])->call('save')->assertNotified('Not saved');
        $this->assertSame('acpm-private', Setting::get('bunny_private_zone'));

        $this->actingAs(User::factory()->create()->assignRole('editor'))->get('/admin/bunny')->assertForbidden();
    }

    public function test_video_uploads_follow_the_quality_setting(): void
    {
        $this->connect();
        $this->postJson('/admin/videos/upload', ['title' => 'Talk'])->assertUnauthorized();
        $this->actingAs(User::factory()->create())->postJson('/admin/videos/upload', ['title' => 'Talk'])->assertForbidden();
        $this->actingAs($this->admin());
        $this->assertSame('240p,360p,480p,720p', $this->postJson('/admin/videos/upload', ['title' => 'Talk'])->assertOk()->json('headers.EnabledResolutions'));

        Livewire::test(Settings::class)->fillForm(['video_quality' => '480'])->call('save')->assertHasNoFormErrors();
        $res = $this->postJson('/admin/videos/upload', ['title' => 'Talk'])->assertOk();
        $h = $res->json('headers');
        $this->assertSame('240p,360p,480p', $h['EnabledResolutions']);
        $this->assertSame(hash('sha256', '55'.'stream-key'.$h['AuthorizationExpire'].'abc-123'), $h['AuthorizationSignature']);
        $this->assertStringNotContainsString('stream-key', $res->getContent());

        parse_str((string) parse_url(Media::embed($res->json('url'))['src'], PHP_URL_QUERY), $q);
        $this->assertSame(hash('sha256', 'token-key'.'abc-123'.$q['expires']), $q['token']);
        $this->assertStringNotContainsString('token=', Media::embed('https://iframe.mediadelivery.net/embed/99/abc-123')['src'], 'not our library');
    }

    public function test_the_videos_page_lists_and_lowers(): void
    {
        $this->connect();
        Setting::put('video_quality', '480');
        $base = ['length' => 65, 'storageSize' => 5000000, 'dateUploaded' => '2026-12-01T10:00:00', 'encodeProgress' => 100, 'status' => 4];
        $this->videos = [
            ['guid' => 'v1', 'title' => 'Sharp', 'availableResolutions' => '360p,480p,720p,1080p'] + $base,
            ['guid' => 'v2', 'title' => 'Fine', 'availableResolutions' => '240p,360p'] + $base,
            ['guid' => 'v3', 'title' => 'Only high', 'availableResolutions' => '1080p'] + $base,
            ['guid' => 'v4', 'title' => 'Busy', 'availableResolutions' => '360p,720p', 'status' => 3] + $base,
        ];
        $this->actingAs($this->admin());
        Livewire::test(Videos::class)->assertOk()->assertSee('Sharp')->assertSee('1080p')->assertSee('01:05')->callTableAction('lowerAll')->assertNotified('1 video lowered to 480p');
        $cleanups = array_values(preg_grep('/cleanup/', $this->calls));
        $this->assertCount(1, $cleanups);
        $this->assertStringContainsString('/videos/v1/resolutions/cleanup?resolutionsToDelete=720p%2C1080p', $cleanups[0]);

        $course = Course::create(['title' => 'Test', 'slug' => 'test', 'status' => 'published']);
        $lesson = Lesson::create(['course_id' => $course->id, 'title' => 'One', 'slug' => 'one']);
        Livewire::test(EditLesson::class, ['record' => $lesson->id])->assertOk()->assertSee('Upload a video')->assertSee('acpmVideoUpload', false)->assertSee('data.video_url', false);
    }
}
