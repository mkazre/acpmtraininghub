<?php

namespace Tests\Feature;

use App\Models\Course;
use App\Support\Media;
use App\Support\PendingMigrations;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CourseMediaTest extends TestCase
{
    use RefreshDatabase;

    private function course(array $data = []): Course
    {
        return Course::create($data + ['title' => 'Test', 'slug' => 'test', 'status' => 'published', 'access_mode' => 'closed'])->fresh();
    }

    public function test_no_media_shows_no_block_and_one_image_is_not_a_slider(): void
    {
        $course = $this->course();
        $this->get('/courses/test')->assertOk()->assertDontSee('Featured media');
        $course->update(['featured_image' => 'courses/a.jpg']);
        $this->get('/courses/test')->assertOk()->assertSee('Featured media')->assertDontSee('carousel');
    }

    public function test_gallery_makes_a_slider_starting_with_the_featured_video(): void
    {
        $course = $this->course(['featured_image' => 'courses/a.jpg', 'featured_video_url' => 'https://youtu.be/abcdefghijk', 'gallery' => [
            ['type' => 'image', 'image' => 'courses/b.jpg', 'caption' => 'Delegates'],
            ['type' => 'video_file', 'video_file' => 'courses/videos/c.mp4', 'image' => null],
            ['type' => 'video_link', 'video_url' => 'https://example.com/page'], // not playable, skipped
            ['type' => 'image', 'image' => null],
        ]]);
        $slides = $course->mediaSlides();
        $this->assertSame(['video', 'image', 'video'], array_column($slides, 'type'));
        $this->assertStringContainsString('courses/a.jpg', $slides[0]['poster']);
        $this->get('/courses/test')->assertOk()->assertSee('carousel')->assertSee('Delegates')->assertDontSee('example.com/page');
    }

    public function test_only_known_video_links_are_accepted(): void
    {
        $this->assertTrue(Media::playable('https://vimeo.com/123456'));
        $this->assertTrue(Media::playable('https://cdn.test/a.mp4'));
        $this->assertFalse(Media::playable('https://example.com/page'));
        $this->assertFalse(Media::playable('javascript:alert(1)'));
    }

    public function test_the_update_flag_is_cleared_after_migrating(): void
    {
        file_put_contents(PendingMigrations::flag(), '');
        PendingMigrations::run();
        $this->assertFileDoesNotExist(PendingMigrations::flag());
    }
}
