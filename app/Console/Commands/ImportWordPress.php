<?php

namespace App\Console\Commands;

use App\Models\CertificateTemplate;
use App\Models\Course;
use App\Models\CourseCategory;
use App\Models\Group;
use App\Models\Lesson;
use App\Models\Question;
use App\Models\Quiz;
use App\Models\Topic;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use SimpleXMLElement;

/**
 * Imports LearnDash content from a WordPress export (WXR) file.
 *
 * Imports courses, lessons, topics, quizzes, questions, certificates and groups, and downloads every
 * file they use (featured images, certificate backgrounds, PDFs, slides, videos) from the old site, so
 * nothing depends on the old WordPress site once it is switched off.
 *
 * Safe to re-run: records are matched on their WordPress IDs and updated, never duplicated.
 * WordPress exports do not contain quiz answers (LearnDash keeps them in its ProQuiz tables), users,
 * orders, essays or assignments; see the summary this command prints.
 */
class ImportWordPress extends Command
{
    protected $signature = 'acpm:import-wordpress
        {file : Path to the WordPress export (.xml)}
        {--dry-run : Report what would be imported without changing anything}
        {--no-download : Skip downloading media (keeps links to the old site)}
        {--source-url= : Where the old WordPress site lives now, e.g. https://old.acpmtraininghub.com (files are downloaded from there)}';

    protected $description = 'Import LearnDash courses, lessons, quizzes, certificates and media from a WordPress export';

    /** @var array<int, array> */
    private array $items = [];

    private array $stats = [];

    private array $warnings = [];

    private string $baseUrl = '';

    public function handle(): int
    {
        $file = $this->argument('file');
        if (! is_file($file)) {
            $this->error("File not found: $file");

            return self::FAILURE;
        }

        $this->parse($file);
        $dry = (bool) $this->option('dry-run');

        $courses = $this->ofType('sfwd-courses');
        $this->info(sprintf('Found %d courses, %d lessons, %d topics, %d quizzes, %d questions, %d certificates, %d groups, %d media files.',
            count($courses), count($this->ofType('sfwd-lessons')), count($this->ofType('sfwd-topic')), count($this->ofType('sfwd-quiz')),
            count($this->ofType('sfwd-question')), count($this->ofType('sfwd-certificates')), count($this->ofType('groups')), count($this->ofType('attachment'))));

        if ($dry) {
            foreach ($courses as $id => $c) {
                $this->line(sprintf('  %-9s %s', $c['status'], $c['title']));
            }
            $this->warn('Dry run: nothing was changed.');

            return self::SUCCESS;
        }

        DB::transaction(function () use ($courses) {
            $certMap = [];
            foreach ($courses as $c) {
                $certId = (int) ($c['meta']['_ld_certificate'] ?? 0);
                if ($certId && isset($this->items[$certId]) && ! isset($certMap[$certId])) {
                    $certMap[$certId] = $this->importCertificate($certId);
                }
            }
            foreach ($courses as $id => $c) {
                $this->importCourse($id, $c, $certMap);
            }
            $this->importGroups();
        });

        $this->summary();

        return self::SUCCESS;
    }

    // ---------------------------------------------------------------- parsing

    private function parse(string $file): void
    {
        $xml = simplexml_load_file($file, SimpleXMLElement::class, LIBXML_NOCDATA | LIBXML_PARSEHUGE);
        $ns = $xml->getNamespaces(true);
        $this->baseUrl = rtrim((string) $xml->channel->children($ns['wp'])->base_site_url, '/');

        foreach ($xml->channel->item as $it) {
            $wp = $it->children($ns['wp']);
            $meta = [];
            foreach ($wp->postmeta as $pm) {
                $meta[(string) $pm->meta_key] = (string) $pm->meta_value; // later duplicates win
            }
            $terms = [];
            foreach ($it->category as $cat) {
                $terms[(string) $cat['domain']][] = (string) $cat;
            }
            $this->items[(int) $wp->post_id] = [
                'id' => (int) $wp->post_id,
                'type' => (string) $wp->post_type,
                'title' => html_entity_decode((string) $it->title, ENT_QUOTES | ENT_HTML5),
                'slug' => urldecode((string) $wp->post_name),
                'status' => (string) $wp->status,
                'parent' => (int) $wp->post_parent,
                'order' => (int) $wp->menu_order,
                'date' => (string) $wp->post_date,
                'content' => (string) $it->children($ns['content'])->encoded,
                'excerpt' => (string) $it->children($ns['excerpt'])->encoded,
                'url' => (string) $wp->attachment_url,
                'meta' => $meta,
                'terms' => $terms,
            ];
        }
    }

    private function ofType(string $type): array
    {
        return array_filter($this->items, fn ($i) => $i['type'] === $type);
    }

    private function unser(?string $v): array
    {
        if (! $v) {
            return [];
        }
        $r = @unserialize($v, ['allowed_classes' => false]);

        return is_array($r) ? $r : [];
    }

    // ---------------------------------------------------------------- certificates

    private function importCertificate(int $wpId): CertificateTemplate
    {
        $c = $this->items[$wpId];
        $opts = $this->unser($c['meta']['learndash_certificate_options'] ?? '');
        $bgUrl = $this->attachmentUrl((int) ($c['meta']['_thumbnail_id'] ?? 0));
        $bg = $bgUrl ? $this->download($bgUrl, 'public', 'certificates/backgrounds') : null;
        if (! $bg) {
            $this->warnings[] = "Certificate \"{$c['title']}\" has no background image; it will use the ACPM default design.";
        }

        // ACPM's two certificate designs: the CIC "Certificate of Attendance" and the older plain design.
        // Name and date are placed on the blank lines of each design.
        $cic = (bool) preg_match('/\bCIC\b/', $c['title']);
        $fields = $cic
            ? [
                ['key' => 'recipient_name', 'x' => 50, 'y' => 33.5, 'font_size' => 24, 'font_weight' => '700', 'color' => '#12263F', 'align' => 'center', 'width' => 46],
                ['key' => 'completed_date', 'x' => 15.5, 'y' => 72, 'font_size' => 11, 'font_weight' => '600', 'color' => '#12263F', 'align' => 'center', 'width' => 18],
            ]
            : [
                ['key' => 'recipient_name', 'x' => 50, 'y' => 37, 'font_size' => 24, 'font_weight' => '700', 'color' => '#12263F', 'align' => 'center', 'width' => 60],
                ['key' => 'completed_date', 'x' => 11, 'y' => 63.5, 'font_size' => 11, 'font_weight' => '400', 'color' => '#12263F', 'align' => 'center', 'width' => 14],
            ];
        // Certificate number and verify link in the bottom margin so every certificate can be verified
        $fields[] = ['key' => 'number', 'x' => 30, 'y' => 96.2, 'font_size' => 6.5, 'font_weight' => '400', 'color' => '#4A5A6E', 'align' => 'center', 'width' => 40];
        $fields[] = ['key' => 'verify_url', 'x' => 70, 'y' => 96.2, 'font_size' => 6.5, 'font_weight' => '400', 'color' => '#4A5A6E', 'align' => 'center', 'width' => 50];

        $tpl = CertificateTemplate::updateOrCreate(['wp_post_id' => $wpId], [
            'name' => $c['title'],
            'orientation' => ($opts['pdf_page_orientation'] ?? 'L') === 'P' ? 'portrait' : 'landscape',
            'background' => $bg,
            'fields' => $fields,
            'is_default' => false,
        ]);
        $this->count('certificates');

        return $tpl;
    }

    // ---------------------------------------------------------------- courses

    private function importCourse(int $wpId, array $c, array $certMap): void
    {
        $settings = $this->unser($c['meta']['_sfwd-courses'] ?? '');
        $steps = $this->unser($c['meta']['ld_course_steps'] ?? '')['steps']['h'] ?? [];

        $content = $this->convertContent($c['content'], "course \"{$c['title']}\"", false);
        $summary = trim($c['meta']['_learndash_course_grid_short_description'] ?? '') ?: trim($settings['sfwd-courses_course_short_description'] ?? '');
        $summary = $summary !== '' ? $summary : (trim($c['excerpt']) ?: null);

        $priceType = $settings['sfwd-courses_course_price_type'] ?? ($c['meta']['_ld_price_type'] ?? '');
        $access = match ($priceType) {
            'open' => 'open',
            'free' => 'free',
            'paynow' => 'buy',
            'subscribe' => 'recurring',
            default => 'closed',
        };
        $price = (float) preg_replace('/[^\d.]/', '', (string) ($settings['sfwd-courses_course_price'] ?? ''));

        $thumbUrl = $this->attachmentUrl((int) ($c['meta']['_thumbnail_id'] ?? 0));
        $image = $thumbUrl ? $this->download($thumbUrl, 'public', 'courses') : null;

        $certId = (int) ($c['meta']['_ld_certificate'] ?? 0);
        $isCic = (bool) preg_match('/Construction Industry Conversation|\bCIC\b/i', $c['title']);

        $course = Course::withTrashed()->firstOrNew(['wp_course_id' => $wpId]);
        $course->fill([
            'title' => $c['title'],
            'slug' => $course->exists ? $course->slug : $this->uniqueSlug(Course::withTrashed(), $c['slug'] ?: Str::slug($c['title'])),
            'summary' => $summary,
            'description' => $content['html'] ?: null,
            'featured_image' => $image ?? $course->featured_image,
            'og_image' => $image ?? $course->og_image,
            'category_id' => $course->category_id ?? $this->categoryFor($c['title']),
            'format' => $isCic ? 'webinar' : 'online',
            'access_mode' => $access,
            'price_cents' => (int) round($price * 100),
            'access_days' => ($settings['sfwd-courses_expire_access'] ?? '') === 'on' ? ((int) ($settings['sfwd-courses_expire_access_days'] ?? 0) ?: null) : null,
            'linear_progression' => ($settings['sfwd-courses_course_disable_lesson_progression'] ?? '') !== 'on',
            'certificate_template_id' => $certMap[$certId]->id ?? null,
            'certificate_enabled' => isset($certMap[$certId]),
            'status' => $c['status'] === 'publish' ? 'published' : 'draft',
            'published_at' => $c['status'] === 'publish' ? ($course->published_at ?? $c['date']) : null,
        ]);
        $course->deleted_at = null;
        $course->save();
        $this->count('courses');

        // Tags become course terms if the course model supports them; otherwise they are listed in the summary
        if (! empty($c['terms']['ld_course_tag'])) {
            $this->stats['course tags seen'] = ($this->stats['course tags seen'] ?? 0) + count($c['terms']['ld_course_tag']);
        }

        // Lessons, topics and quizzes in LearnDash's course-builder order
        $sort = 0;
        $keepLessons = [];
        $keepQuizzes = [];
        foreach ($steps['sfwd-lessons'] ?? [] as $lessonWpId => $children) {
            if (! isset($this->items[$lessonWpId])) {
                $this->warnings[] = "Course \"{$c['title']}\" refers to lesson #$lessonWpId, which is not in the export.";

                continue;
            }
            $lesson = $this->importLesson($course, (int) $lessonWpId, ++$sort);
            $keepLessons[] = $lesson->id;
            $tSort = 0;
            foreach ($children['sfwd-topic'] ?? [] as $topicWpId => $topicChildren) {
                if (isset($this->items[$topicWpId])) {
                    $this->importTopic($lesson, (int) $topicWpId, ++$tSort);
                }
                foreach ($topicChildren['sfwd-quiz'] ?? [] as $qWpId => $_) {
                    $keepQuizzes[] = $this->importQuiz($course, (int) $qWpId, ++$sort, $lesson)?->id;
                }
            }
            foreach ($children['sfwd-quiz'] ?? [] as $qWpId => $_) {
                $keepQuizzes[] = $this->importQuiz($course, (int) $qWpId, ++$sort, $lesson)?->id;
            }
        }
        foreach ($steps['sfwd-quiz'] ?? [] as $qWpId => $_) {
            $keepQuizzes[] = $this->importQuiz($course, (int) $qWpId, 1000 + (++$sort))?->id;
        }

        // Remove steps that were removed from the course in WordPress since a previous import
        $course->lessons()->whereNotNull('wp_post_id')->whereNotIn('id', $keepLessons)->get()->each->delete();
        $course->quizzes()->whereNotNull('wp_post_id')->whereNotIn('id', array_filter($keepQuizzes))->get()->each->delete();
        $course->flushSteps();
    }

    private function categoryFor(string $title): ?int
    {
        $rules = [
            '/Construction Industry Conversation|\bCIC\b/i' => 'Construction Industry Conversations',
            '/Work Integrated Learning/i' => 'Structured Candidacy Programme',
            '/Project Management|Contract|Risk|Supply Chain|Safety|Construction|Archiving|Records|Digitali[sz]ation|Temporary Works/i' => 'Construction & Project Management Practice',
            '/.*/' => 'Professional & Leadership Development',
        ];
        foreach ($rules as $re => $name) {
            if (preg_match($re, $title)) {
                return CourseCategory::where('name', $name)->value('id');
            }
        }

        return null;
    }

    private function importLesson(Course $course, int $wpId, int $sort): Lesson
    {
        $l = $this->items[$wpId];
        $content = $this->convertContent($l['content'], "lesson \"{$l['title']}\"");
        $lesson = Lesson::firstOrNew(['course_id' => $course->id, 'wp_post_id' => $wpId]);
        $lesson->fill([
            'title' => $l['title'],
            'slug' => $lesson->exists ? $lesson->slug : $this->uniqueSlug(Lesson::where('course_id', $course->id), $l['slug'] ?: Str::slug($l['title'])),
            'body' => $content['html'] ?: null,
            'video_url' => $content['video'],
            'materials' => $content['materials'] ?: null,
            'sort' => $sort,
        ]);
        $lesson->save();
        $this->count('lessons');

        return $lesson;
    }

    private function importTopic(Lesson $lesson, int $wpId, int $sort): Topic
    {
        $t = $this->items[$wpId];
        $content = $this->convertContent($t['content'], "topic \"{$t['title']}\"");
        $topic = Topic::firstOrNew(['lesson_id' => $lesson->id, 'wp_post_id' => $wpId]);
        $topic->fill([
            'title' => $t['title'],
            'slug' => $topic->exists ? $topic->slug : $this->uniqueSlug(Topic::where('lesson_id', $lesson->id), $t['slug'] ?: Str::slug($t['title'])),
            'body' => $content['html'] ?: null,
            'video_url' => $content['video'],
            'materials' => $content['materials'] ?: null,
            'sort' => $sort,
        ]);
        $topic->save();
        $this->count('topics');

        return $topic;
    }

    // ---------------------------------------------------------------- quizzes

    private function importQuiz(Course $course, int $wpId, int $sort, ?Lesson $lesson = null): ?Quiz
    {
        if (! isset($this->items[$wpId])) {
            $this->warnings[] = "Course \"{$course->title}\" refers to quiz #$wpId, which is not in the export.";

            return null;
        }
        $q = $this->items[$wpId];
        $s = $this->unser($q['meta']['_sfwd-quiz'] ?? '');
        $description = trim(strip_tags($this->convertContent($q['content'], "quiz \"{$q['title']}\"")['html'], '<p><strong><em><br><ul><ol><li><a>'));
        $repeats = $s['sfwd-quiz_repeats'] ?? '';
        $timeLimit = (int) ($s['sfwd-quiz_timeLimit'] ?? 0);

        $quiz = Quiz::firstOrNew(['wp_post_id' => $wpId]);
        $quiz->fill([
            'course_id' => $course->id,
            'lesson_id' => $lesson?->id,
            'section_id' => null,
            'title' => $q['title'],
            'slug' => $quiz->exists ? $quiz->slug : $this->uniqueSlug(Quiz::where('course_id', $course->id), $q['slug'] ?: Str::slug($q['title'])),
            'description' => $description !== '' ? $description : null,
            'pass_percent' => (int) ($s['sfwd-quiz_passingpercentage'] ?? 70) ?: 70,
            'time_limit_seconds' => $timeLimit > 0 ? $timeLimit : null,
            'max_attempts' => ($s['sfwd-quiz_retry_restrictions'] ?? '') === 'on' && $repeats !== '' ? ((int) $repeats + 1) : null,
            'randomise_questions' => ! empty($s['sfwd-quiz_questionRandom']),
            'randomise_answers' => ! empty($s['sfwd-quiz_answerRandom']),
            'show_correct_answers' => ! empty($s['sfwd-quiz_showReviewQuestion']),
            'required_for_completion' => true,
            'wp_pro_id' => (int) ($q['meta']['quiz_pro_id'] ?? 0) ?: null,
            'sort' => $sort,
        ]);
        $quiz->save();
        $this->count('quizzes');

        // Question order comes from the quiz's own list (post ID => ProQuiz ID)
        $list = $this->unser($q['meta']['ld_quiz_questions'] ?? '');
        $keep = [];
        $i = 0;
        foreach ($list as $qPostId => $proId) {
            if (! isset($this->items[$qPostId])) {
                $this->warnings[] = "Quiz \"{$q['title']}\" refers to question #$qPostId, which is not in the export.";

                continue;
            }
            $keep[] = $this->importQuestion($quiz, (int) $qPostId, (int) $proId, ++$i)->id;
        }
        $quiz->questions()->whereNotNull('wp_post_id')->whereNotIn('id', $keep)->delete();

        return $quiz;
    }

    private function importQuestion(Quiz $quiz, int $wpId, int $proId, int $sort): Question
    {
        $q = $this->items[$wpId];
        $type = match ($q['meta']['question_type'] ?? 'single') {
            'multiple' => 'multiple',
            'free_answer' => 'free_text',
            'sort_answer' => 'sorting',
            'matrix_sort_answer' => 'matching',
            'cloze_answer' => 'fill_blank',
            'essay' => 'essay',
            default => 'single',
        };
        $prompt = $this->convertContent($q['content'], "question in \"{$quiz->title}\"")['html'];

        $question = Question::firstOrNew(['quiz_id' => $quiz->id, 'wp_post_id' => $wpId]);
        $question->fill([
            'type' => $type,
            'prompt' => $prompt !== '' ? $prompt : e($q['title']),
            'points' => (float) ($q['meta']['question_points'] ?? 1) ?: 1,
            'wp_pro_id' => $proId ?: ((int) ($q['meta']['question_pro_id'] ?? 0) ?: null),
            'sort' => $sort,
        ]);
        $question->save();
        $this->count('questions');
        if ($type !== 'essay' && ! $question->answers()->exists()) {
            $this->count('questions without answers');
        }

        return $question;
    }

    // ---------------------------------------------------------------- groups

    private function importGroups(): void
    {
        foreach ($this->ofType('groups') as $wpId => $g) {
            $group = Group::updateOrCreate(['wp_post_id' => $wpId], [
                'name' => $g['title'],
                'notes' => 'Imported from the old WordPress site. Members were not part of the export.',
            ]);
            // LearnDash stores group access on the course as learndash_group_enrolled_{groupId}
            $courseIds = Course::whereIn('wp_course_id', collect($this->ofType('sfwd-courses'))
                ->filter(fn ($c) => isset($c['meta']["learndash_group_enrolled_$wpId"]))->keys())->pluck('id');
            $group->courses()->syncWithoutDetaching($courseIds->all());
            $this->count('groups');
        }
    }

    // ---------------------------------------------------------------- content conversion

    /**
     * Turns Gutenberg markup into clean HTML for our lesson pages.
     * The first video becomes the step's tracked video; file and PDF blocks become protected
     * downloadable materials; images are downloaded and re-linked.
     *
     * @return array{html: string, video: ?string, materials: array}
     */
    private function convertContent(string $html, string $context, bool $extractVideo = true): array
    {
        $video = $extractVideo ? null : false;
        $materials = [];
        $extraVideos = [];

        // Video embeds (YouTube / Vimeo)
        $html = preg_replace_callback('~<!-- wp:embed (\{.*?\}) -->(.*?)<!-- /wp:embed -->~s', function ($m) use (&$video, &$extraVideos) {
            $attrs = json_decode($m[1], true) ?: [];
            $url = $attrs['url'] ?? trim(strip_tags($m[2]));
            if (! $url) {
                return '';
            }
            if ($video === null) {
                $video = $url;

                return '';
            }
            $embed = \App\Support\Media::embed($url);

            return $embed ? '<div class="b-video"><iframe src="'.e($embed['src']).'" allowfullscreen title="Video"></iframe></div>' : '<p><a href="'.e($url).'">'.e($url).'</a></p>';
        }, $html);

        // Self-hosted videos
        $html = preg_replace_callback('~<!-- wp:video (\{.*?\}) -->(.*?)<!-- /wp:video -->~s', function ($m) use (&$video, $context) {
            $attrs = json_decode($m[1], true) ?: [];
            $url = $this->attachmentUrl((int) ($attrs['id'] ?? 0)) ?: (preg_match('~src="([^"]+)"~', $m[2], $s) ? $s[1] : null);
            $local = $url ? $this->download($url, 'public', 'videos') : null;
            $src = $local ? \App\Support\Media::url($local) : ($this->option('no-download') ? $url : null);
            if (! $src) {
                $this->warnings[] = "A video in $context could not be found.";

                return '';
            }
            if ($video === null) {
                $video = $src;

                return '';
            }

            return '<video controls controlsList="nodownload" preload="metadata" src="'.e($src).'" style="width:100%"></video>';
        }, $html);

        // File blocks and PDF embedder blocks become materials
        $html = preg_replace_callback('~<!-- wp:(file|pdfemb/pdf-embedder-viewer)( \{.*?\})? (?:/-->|-->(.*?)<!-- /wp:\1 -->)~s', function ($m) use (&$materials, $context) {
            $attrs = json_decode(trim($m[2] ?? ''), true) ?: [];
            $inner = $m[3] ?? '';
            $url = $attrs['href'] ?? ($attrs['url'] ?? null);
            if (! $url && ! empty($attrs['id'])) {
                $url = $this->attachmentUrl((int) $attrs['id']);
            }
            if (! $url && preg_match('~href="([^"]+)"~', $inner, $h)) {
                $url = $h[1];
            }
            if (! $url) {
                return ''; // empty placeholder block
            }
            $name = '';
            if (preg_match('~<a id="wp-block-file[^"]*"[^>]*>(.*?)</a>~s', $inner, $a)) {
                $name = trim(html_entity_decode(strip_tags($a[1]), ENT_QUOTES | ENT_HTML5));
            }
            if ($name === '' || str_starts_with(strtolower($name), 'click here')) {
                $name = $this->niceFileName($url);
            }
            $path = $this->download($url, 'local', 'materials/wp');
            if ($path) {
                $materials[] = ['name' => Str::limit($name, 150), 'path' => $path];
            } else {
                $this->warnings[] = "Could not download \"$name\" for $context ($url).";
            }

            return '';
        }, $html);

        // Images: download and re-link
        $html = preg_replace_callback('~<img[^>]+src="([^"]+)"[^>]*>~', function ($m) {
            if (! $this->isOldSiteUpload($m[1])) {
                return $m[0];
            }
            $local = $this->download($m[1], 'public', 'content');

            return $local ? str_replace($m[1], \App\Support\Media::url($local), preg_replace('~\s(srcset|sizes)="[^"]*"~', '', $m[0])) : $m[0];
        }, $html);

        // Links to old-site uploads that remain in the text: download and re-link (protected materials for documents)
        $html = preg_replace_callback('~href="([^"]+)"~', function ($m) use (&$materials) {
            if (! $this->isOldSiteUpload($m[1])) {
                return $m[0];
            }
            $local = $this->download($m[1], 'public', 'content');

            return $local ? 'href="'.e(\App\Support\Media::url($local)).'"' : $m[0];
        }, $html);

        // Strip Gutenberg comments, presentation classes and leftovers
        $html = preg_replace('~<!--.*?-->~s', '', $html);
        $html = preg_replace('~\sclass="[^"]*(wp-block|has-|is-style|wp-embed)[^"]*"~', '', $html);
        $html = preg_replace('~<div style="height:\d+px" aria-hidden="true"\s*></div>~', '', $html);
        $html = preg_replace('~<p>\s*\*{2,}Enter Rest Below\.*\s*</p>~i', '', $html); // template placeholder text
        $html = preg_replace('~<p>(\s|&nbsp;)*</p>~', '', $html);
        $html = preg_replace('~(<hr\s*/?>\s*){2,}~', '<hr/>', $html);
        $html = preg_replace("~\n{3,}~", "\n\n", $html);
        $html = trim($html);
        // A body that is only rules and spacing is empty
        if (trim(strip_tags($html, '<img><iframe><video>')) === '') {
            $html = '';
        }

        return ['html' => $html, 'video' => $video ?: null, 'materials' => $materials];
    }

    private function isOldSiteUpload(string $url): bool
    {
        $host = parse_url($this->baseUrl, PHP_URL_HOST);

        return (bool) preg_match('~^https?://(www\.)?'.preg_quote($host, '~').'/wp-content/uploads/~i', $url);
    }

    private function niceFileName(string $url): string
    {
        $base = pathinfo(parse_url($url, PHP_URL_PATH), PATHINFO_FILENAME);
        $base = preg_replace('/-scaled$|-\d+x\d+$/', '', urldecode($base));

        return trim(preg_replace('/[-_]+/', ' ', $base));
    }

    private function attachmentUrl(int $id): ?string
    {
        $a = $this->items[$id] ?? null;

        return $a && $a['type'] === 'attachment' && $a['url'] ? $a['url'] : null;
    }

    // ---------------------------------------------------------------- downloads

    /** Downloads a file once (cached) and stores it on the given disk. Returns the stored path or null. */
    private function download(string $url, string $disk, string $dir): ?string
    {
        if ($this->option('no-download')) {
            return null;
        }
        $url = html_entity_decode($url, ENT_QUOTES | ENT_HTML5);
        $path = parse_url($url, PHP_URL_PATH) ?: '';
        $ext = strtolower(pathinfo($path, PATHINFO_EXTENSION));
        $allowed = ['jpg', 'jpeg', 'png', 'gif', 'webp', 'svg', 'pdf', 'ppt', 'pptx', 'doc', 'docx', 'xls', 'xlsx', 'mp4', 'webm', 'mp3', 'zip'];
        if (! in_array($ext, $allowed, true)) {
            $this->warnings[] = "Skipped a file with an unsupported type: $url";

            return null;
        }
        // Older content links to retired ACPM domains; the same upload usually exists on the main site
        $candidates = [$url];
        if (str_contains($path, '/wp-content/uploads/') && ! $this->isOldSiteUpload($url)) {
            $candidates[] = $this->baseUrl.substr($path, strpos($path, '/wp-content/uploads/'));
        }
        // Once the new site is on the main domain, the old uploads are fetched from where the old site now lives
        if (($source = rtrim((string) $this->option('source-url'), '/')) && str_contains($path, '/wp-content/uploads/')) {
            array_unshift($candidates, $source.substr($path, strpos($path, '/wp-content/uploads/')));
        }
        $name = Str::limit(Str::slug(pathinfo(urldecode($path), PATHINFO_FILENAME)), 120, '').'-'.substr(md5($url), 0, 8).'.'.$ext;
        $target = "$dir/$name";
        if (Storage::disk($disk)->exists($target)) {
            return $target;
        }

        try {
            foreach ($candidates as $try) {
                try {
                    $res = Http::timeout(300)->connectTimeout(15)->withOptions(['stream' => true])->get($try);
                } catch (\Illuminate\Http\Client\ConnectionException) {
                    $res = null;
                }
                if ($res?->successful()) {
                    break;
                }
            }
            if (! $res?->successful()) {
                $this->warnings[] = 'Download failed'.($res ? " ({$res->status()})" : ' (site unreachable)').": $url";

                return null;
            }
            Storage::disk($disk)->put($target, $res->toPsrResponse()->getBody()->detach());
            $this->count('files downloaded');
            $this->stats['MB downloaded'] = round(($this->stats['MB downloaded'] ?? 0) + Storage::disk($disk)->size($target) / 1048576, 1);

            return $target;
        } catch (\Throwable $e) {
            $this->warnings[] = "Download failed: $url (".$e->getMessage().')';

            return null;
        }
    }

    // ---------------------------------------------------------------- helpers

    private function uniqueSlug($query, string $slug): string
    {
        $slug = Str::slug($slug) ?: 'item';
        $base = Str::limit($slug, 180, '');
        $candidate = $base;
        $n = 2;
        while ((clone $query)->where('slug', $candidate)->exists()) {
            $candidate = $base.'-'.$n++;
        }

        return $candidate;
    }

    private function count(string $key): void
    {
        $this->stats[$key] = ($this->stats[$key] ?? 0) + 1;
    }

    private function summary(): void
    {
        $this->newLine();
        $this->info('Imported');
        $this->table(['What', 'Count'], collect($this->stats)->map(fn ($v, $k) => [$k, $v])->values()->all());

        $skipped = [];
        foreach (['sfwd-lessons' => 'lessons', 'sfwd-topic' => 'topics', 'sfwd-quiz' => 'quizzes', 'sfwd-question' => 'questions'] as $type => $label) {
            $used = (match ($type) {
                'sfwd-lessons' => Lesson::whereNotNull('wp_post_id')->pluck('wp_post_id'),
                'sfwd-topic' => Topic::whereNotNull('wp_post_id')->pluck('wp_post_id'),
                'sfwd-quiz' => Quiz::whereNotNull('wp_post_id')->pluck('wp_post_id'),
                'sfwd-question' => Question::whereNotNull('wp_post_id')->pluck('wp_post_id'),
            })->flip();
            $n = collect($this->ofType($type))->keys()->reject(fn ($id) => isset($used[$id]))->count();
            if ($n) {
                $skipped[] = "$n $label belong to courses that are no longer in WordPress, so they were left out";
            }
        }
        $notImported = collect(['page' => 'pages', 'ct_template' => 'Oxygen templates', 'bnfw_notification' => 'notification templates', 'nav_menu_item' => 'menu items', 'wpcf7_contact_form' => 'contact forms'])
            ->map(fn ($label, $type) => ($n = count($this->ofType($type))) ? "$n $label (the new site has its own)" : null)->filter();

        if ($skipped || $notImported->isNotEmpty()) {
            $this->newLine();
            $this->info('Left out on purpose');
            foreach (array_merge($skipped, $notImported->values()->all()) as $line) {
                $this->line("  - $line");
            }
        }
        if ($this->warnings) {
            $this->newLine();
            $this->warn('Warnings');
            foreach (array_unique($this->warnings) as $w) {
                $this->line("  - $w");
            }
        }
        if (($this->stats['questions without answers'] ?? 0) > 0) {
            $this->newLine();
            $this->warn('Quiz answers are not included in WordPress exports. Export the LearnDash ProQuiz question table to add them.');
        }
    }
}
