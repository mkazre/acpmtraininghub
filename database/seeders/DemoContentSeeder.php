<?php

namespace Database\Seeders;

use App\Models\Answer;
use App\Models\Assignment;
use App\Models\Bookmark;
use App\Models\Comment;
use App\Models\Course;
use App\Models\CourseAnnouncement;
use App\Models\CourseCategory;
use App\Models\CpdEntry;
use App\Models\Enrolment;
use App\Models\Facilitator;
use App\Models\FormDefinition;
use App\Models\Group;
use App\Models\LearningActivity;
use App\Models\Lesson;
use App\Models\LessonNote;
use App\Models\LiveSession;
use App\Models\Order;
use App\Models\Post;
use App\Models\Product;
use App\Models\Question;
use App\Models\Quiz;
use App\Models\QuizAttempt;
use App\Models\Review;
use App\Models\Term;
use App\Models\User;
use App\Services\BadgeService;
use App\Services\EnrolmentService;
use App\Services\ProgressService;
use App\Support\Money;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;

/**
 * Placeholder demo content so every screen can be reviewed before the real course export is imported.
 * All client copy stays in [square brackets]. Prices are SAMPLE values only.
 */
class DemoContentSeeder extends Seeder
{
    protected int $orderSeq = 1000;

    public function run(): void
    {
        $faker = \Faker\Factory::create('en_ZA');
        $faker->seed(2026);
        mt_srand(2026);

        $facilitator = Facilitator::firstOrCreate(['name' => '[Facilitator name]'], ['title' => '[Title, registration, organisation]', 'bio' => '[Facilitator bio to be supplied by ACPM]']);
        $cats = CourseCategory::orderBy('sort')->get()->values();

        // ── Programmes: [format, access, price, member price, cpd, featured]
        $plan = [
            0 => [['conversation', 'buy', 45000, 35000, 1.5, true], ['conversation', 'buy', 45000, 35000, 1.5, false]],
            1 => [['masterclass', 'buy', 185000, 145000, 3, true], ['masterclass', 'buy', 185000, 145000, 3, false]],
            2 => [['summit', 'buy', 350000, 280000, 6, true]],
            3 => [['webinar', 'free', 0, 0, 1, false], ['webinar', 'free', 0, 0, 1, true]],
            4 => [['publication', 'open', 0, 0, 0, false]],
            5 => [['online', 'buy', 650000, 520000, 12, true]],
            6 => [['online', 'buy', 145000, 115000, 3, false]],
            7 => [['webinar', 'buy', 95000, 75000, 3, false], ['online', 'buy', 145000, 115000, 3, false]],
            8 => [['bundle', 'buy', 420000, 340000, 9, true]],
        ];
        $n = 0;
        $courses = collect();
        foreach ($plan as $ci => $rows) {
            foreach ($rows as [$format, $access, $price, $member, $cpd, $featured]) {
                $n++;
                $course = Course::updateOrCreate(['slug' => sprintf('programme-%02d', $n)], [
                    'title' => '[Programme title]',
                    'summary' => '[Programme summary to be supplied by ACPM]',
                    'description' => '<p>[Programme description to be supplied by ACPM]</p><h3>Who should attend</h3><p>[Target audience]</p>',
                    'category_id' => $cats[$ci]->id,
                    'format' => $format,
                    'cpd_credits' => $cpd,
                    'duration_label' => '[Duration]',
                    'access_mode' => $access,
                    'price_cents' => $price,
                    'member_price_cents' => $member ?: null,
                    'access_days' => $access === 'buy' ? 365 : null,
                    'linear_progression' => true,
                    'certificate_enabled' => $format !== 'publication',
                    'facilitator_id' => $facilitator->id,
                    'learning_outcomes' => ['[Learning outcome 1]', '[Learning outcome 2]', '[Learning outcome 3]', '[Learning outcome 4]'],
                    'includes' => ['[Downloadable resources]', '[Access period]', $cpd ? rtrim(rtrim(number_format($cpd, 1), '0'), '.').($cpd == 1 ? ' CPD credit' : ' CPD credits') : 'Free to read', 'PrivySeal digital certificate'],
                    'status' => 'published',
                    'published_at' => now()->subDays(100 - $n * 6),
                    'is_featured' => $featured,
                    'sort' => $n,
                ]);
                if ($format !== 'bundle') {
                    $this->curriculum($course, $format === 'publication' ? 1 : 2);
                }
                if ($access === 'buy') {
                    Product::updateOrCreate(['course_id' => $course->id, 'type' => 'course'], ['name' => $course->title, 'slug' => $course->slug.'-programme', 'price_cents' => $price, 'member_price_cents' => $member, 'is_active' => true]);
                }
                $courses->push($course);
            }
        }
        $bundle = $courses->firstWhere('format', 'bundle');
        $bundle->bundledCourses()->sync($courses->whereIn('format', ['masterclass'])->pluck('id')->push($courses->firstWhere('format', 'summit')->id)->all());
        $courses->firstWhere('slug', 'programme-03')->prerequisites()->sync([]);
        Course::where('slug', 'programme-09')->first()?->lessons()->orderBy('sort')->skip(1)->first()?->update(['assignment_enabled' => true, 'assignment_points' => 10]);

        // ── Live sessions
        foreach ($courses->whereIn('format', ['webinar', 'masterclass', 'summit', 'conversation'])->take(5)->values() as $i => $c) {
            LiveSession::firstOrCreate(['course_id' => $c->id, 'title' => '[Session title]'], [
                'starts_at' => now()->addDays(6 + $i * 9)->setTime(10, 0), 'ends_at' => now()->addDays(6 + $i * 9)->setTime(13, 0),
                'venue' => 'Online (Microsoft Teams)', 'join_url' => null, 'cpd_credits' => 3, 'min_attendance_minutes' => 150,
                'description' => '[Session description]',
            ]);
        }
        LiveSession::firstOrCreate(['course_id' => $courses[2]->id, 'title' => '[Past session title]'], ['starts_at' => now()->subDays(20)->setTime(10, 0), 'ends_at' => now()->subDays(20)->setTime(13, 0), 'venue' => 'Online', 'cpd_credits' => 3]);

        // ── People
        $demo = User::updateOrCreate(['email' => 'learner@acpmtraininghub.test'], [
            'first_name' => '[First name]', 'last_name' => '[Surname]', 'name' => '[Full name]',
            'password' => Hash::make('Learner!2026'), 'email_verified_at' => now(),
            'is_member' => true, 'membership_grade' => '[Membership grade]', 'member_no' => '[Member no.]', 'membership_status' => 'active',
            'council' => '[Registration body]', 'council_reg_no' => '[Number]', 'company' => '[Company]', 'phone' => '[Phone]',
            'last_login_at' => now()->subHours(2), 'show_on_leaderboard' => true,
        ]);
        $demo->syncRoles(['learner']);

        $editor = User::updateOrCreate(['email' => 'editor@acpmtraininghub.test'], ['first_name' => 'Content', 'last_name' => 'Editor', 'name' => 'Content Editor', 'password' => Hash::make('Editor!2026'), 'email_verified_at' => now()]);
        $editor->syncRoles(['editor']);

        $leader = User::updateOrCreate(['email' => 'teamlead@acpmtraininghub.test'], ['first_name' => '[Team leader]', 'last_name' => '', 'name' => '[Team leader]', 'company' => '[Company name]', 'password' => Hash::make('Leader!2026'), 'email_verified_at' => now()]);
        $leader->syncRoles(['group_leader', 'learner']);

        $learners = collect();
        for ($i = 0; $i < 36; $i++) {
            $first = $faker->firstName();
            $last = $faker->lastName();
            $u = User::updateOrCreate(['email' => sprintf('demo.learner%02d@example.com', $i + 1)], [
                'first_name' => $first, 'last_name' => $last, 'name' => "$first $last",
                'company' => $faker->company(), 'password' => Hash::make('Learner!2026'), 'email_verified_at' => now(),
                'is_member' => $i % 3 !== 0, 'member_no' => $i % 3 !== 0 ? 'DEMO-'.str_pad((string) ($i + 100), 4, '0', STR_PAD_LEFT) : null,
                'created_at' => now()->subDays(mt_rand(1, 120)), 'last_login_at' => now()->subDays(mt_rand(0, 30)), 'last_activity_at' => now()->subDays(mt_rand(0, 30)),
            ]);
            $u->syncRoles(['learner']);
            $learners->push($u);
        }

        $enrol = app(EnrolmentService::class);
        $progress = app(ProgressService::class);

        // ── Demo learner journey: 1 complete (+certificate), 1 free complete, 2 in progress, 1 not started
        $journey = [[$courses[2], 1.0, 'purchase'], [$courses[5], 1.0, 'free'], [$courses[3], 0.6, 'purchase'], [$courses[10], 0.25, 'purchase'], [$courses[11], 0.0, 'purchase']];
        foreach ($journey as $k => [$course, $share, $source]) {
            $e = $enrol->enrol($demo, $course, $source, ['enrolled_at' => now()->subDays(40 - $k * 7)]);
            $this->advance($progress, $e, $share);
            if ($source === 'purchase') {
                $this->order($demo, $course, $e->enrolled_at, $e);
            }
        }

        // ── Cohort activity across the last 12 weeks (drives charts and reports)
        $paidCourses = $courses->where('access_mode', 'buy')->where('format', '!=', 'bundle')->values();
        foreach ($learners as $u) {
            foreach ($paidCourses->random(mt_rand(1, 3)) as $course) {
                $at = now()->subDays(mt_rand(1, 84))->setTime(mt_rand(7, 20), mt_rand(0, 59));
                $e = Enrolment::firstOrCreate(['user_id' => $u->id, 'course_id' => $course->id], ['source' => 'purchase', 'enrolled_at' => $at, 'expires_at' => $at->copy()->addDays(365)]);
                $pct = [0, 15, 35, 50, 70, 85, 100, 100, 100][mt_rand(0, 8)];
                $e->forceFill(['progress_percent' => $pct, 'completed_at' => $pct === 100 ? $at->copy()->addDays(mt_rand(3, 25))->min(now()) : null, 'last_step_type' => null])->save();
                if ($pct === 100 && $course->cpd_credits > 0) {
                    CpdEntry::firstOrCreate(['user_id' => $u->id, 'course_id' => $course->id, 'source' => 'course'], ['credits' => $course->cpd_credits, 'cycle_year' => now()->year, 'description' => $course->title, 'awarded_at' => $e->completed_at]);
                }
                $this->order($u, $course, $at, $e);
            }
        }

        // ── Quiz attempts for analytics
        $quizzes = Quiz::whereNull('lesson_id')->get();
        foreach ($learners->take(24) as $u) {
            $q = $quizzes->random();
            $pct = mt_rand(45, 100);
            $at = now()->subDays(mt_rand(1, 60));
            QuizAttempt::create(['quiz_id' => $q->id, 'user_id' => $u->id, 'question_ids' => [], 'started_at' => $at->copy()->subMinutes(14), 'submitted_at' => $at, 'score' => $pct, 'max_score' => 100, 'percent' => $pct, 'passed' => $pct >= $q->pass_percent, 'status' => 'graded', 'answers' => [], 'results' => []]);
        }
        // one essay awaiting grading
        $essayQ = Question::where('type', 'essay')->first();
        if ($essayQ) {
            QuizAttempt::create(['quiz_id' => $essayQ->quiz_id, 'user_id' => $learners[0]->id, 'question_ids' => [$essayQ->id], 'started_at' => now()->subHours(5), 'submitted_at' => now()->subHours(4),
                'score' => 0, 'max_score' => $essayQ->points, 'percent' => 0, 'passed' => null, 'status' => 'pending_review',
                'answers' => [$essayQ->id => '[Learner essay answer]'], 'results' => [$essayQ->id => ['correct' => false, 'earned' => 0, 'points' => $essayQ->points, 'pending' => true, 'feedback' => null]]]);
        }

        // ── Assignment awaiting review
        $aLesson = Lesson::where('assignment_enabled', true)->first();
        if ($aLesson) {
            Storage::disk('local')->put('assignments/demo-assignment.pdf', "%PDF-1.4\n% demo\n");
            $enrol->enrol($learners[1], $aLesson->course, 'admin');
            Assignment::firstOrCreate(['lesson_id' => $aLesson->id, 'user_id' => $learners[1]->id], ['file_path' => 'assignments/demo-assignment.pdf', 'original_name' => 'assignment.pdf', 'status' => 'pending']);
        }

        // ── Group / company seats
        $group = Group::firstOrCreate(['name' => '[Company name] team'], ['company' => '[Company name]', 'seats' => 10]);
        $group->leaders()->syncWithoutDetaching([$leader->id]);
        $group->courses()->syncWithoutDetaching([$courses[3]->id]);
        $group->members()->syncWithoutDetaching($learners->take(6)->pluck('id')->all());
        Enrolment::whereIn('user_id', $learners->take(6)->pluck('id'))->where('course_id', $courses[3]->id)->update(['group_id' => $group->id]);
        foreach ($learners->take(6) as $u) {
            $enrol->enrol($u, $courses[3], 'group', ['group_id' => $group->id]);
        }

        // ── Reviews, discussion, notes, bookmarks, streak
        foreach ($learners->take(7) as $i => $u) {
            Review::firstOrCreate(['user_id' => $u->id, 'course_id' => $courses[2]->id], ['rating' => [5, 5, 4, 5, 4, 5, 5][$i], 'title' => '[Review title]', 'body' => '[Learner review]', 'is_approved' => $i < 6]);
        }
        $firstLesson = $courses[3]->lessons()->orderBy('sort')->first();
        if ($firstLesson) {
            $c1 = Comment::create(['user_id' => $learners[2]->id, 'commentable_type' => Lesson::class, 'commentable_id' => $firstLesson->id, 'body' => '[Discussion question]', 'is_approved' => true]);
            Comment::create(['user_id' => User::role('admin')->first()->id, 'commentable_type' => Lesson::class, 'commentable_id' => $firstLesson->id, 'parent_id' => $c1->id, 'body' => '[Facilitator answer]', 'is_approved' => true, 'is_answer' => true]);
            LessonNote::firstOrCreate(['user_id' => $demo->id, 'notable_type' => Lesson::class, 'notable_id' => $firstLesson->id], ['course_id' => $courses[3]->id, 'body' => '[My note]', 'video_timestamp' => null]);
            Bookmark::firstOrCreate(['user_id' => $demo->id, 'bookmarkable_type' => Lesson::class, 'bookmarkable_id' => $firstLesson->id]);
        }
        $demo->wishlist()->syncWithoutDetaching([$courses[6]->id, $courses[8]->id]);
        foreach (range(0, 4) as $d) {
            LearningActivity::forDay($demo->id, now()->subDays($d))->update(['steps_completed' => mt_rand(1, 4), 'minutes' => mt_rand(15, 70)]);
        }
        CpdEntry::firstOrCreate(['user_id' => $demo->id, 'source' => 'external', 'description' => '[External CPD activity]'], ['credits' => 2, 'cycle_year' => now()->year, 'awarded_at' => now()->subDays(50)]);
        app(BadgeService::class)->evaluate($demo);

        CourseAnnouncement::firstOrCreate(['course_id' => $courses[3]->id, 'title' => '[Announcement title]'], ['user_id' => User::role('admin')->first()->id, 'body' => '<p>[Announcement message]</p>', 'email_learners' => false]);

        // ── Insights
        $research = Term::firstOrCreate(['taxonomy' => 'category', 'slug' => 'research'], ['name' => 'Research']);
        $news = Term::firstOrCreate(['taxonomy' => 'category', 'slug' => 'industry-news'], ['name' => 'Industry news']);
        foreach (range(1, 6) as $i) {
            $p = Post::updateOrCreate(['slug' => 'article-'.$i], [
                'title' => '[Article title]', 'excerpt' => '[Article summary to be supplied by ACPM]', 'body' => '<p>[Article body to be supplied by ACPM]</p>',
                'author_id' => User::role('admin')->first()->id, 'status' => 'published', 'published_at' => now()->subDays($i * 9),
            ]);
            $p->categories()->syncWithoutDetaching([$i % 2 ? $research->id : $news->id]);
        }

        // ── Form submissions
        $form = FormDefinition::where('slug', 'contact')->first();
        foreach ($learners->take(3) as $i => $u) {
            $form?->submissions()->create(['data' => ['first_name' => $u->first_name, 'last_name' => $u->last_name, 'email' => $u->email, 'subject' => 'Company / group bookings', 'message' => '[Enquiry message]'], 'ip' => '127.0.0.1', 'read_at' => $i ? now() : null, 'created_at' => now()->subDays($i * 3)]);
        }
    }

    /** Two sections × three lessons (one with topics), a lesson quiz and a final assessment. */
    protected function curriculum(Course $course, int $sections): void
    {
        if ($course->lessons()->exists()) {
            return;
        }
        $sort = 0;
        $ln = 0;
        for ($s = 1; $s <= $sections; $s++) {
            $section = $course->sections()->create(['title' => '[Module title]', 'sort' => $s]);
            for ($l = 1; $l <= 3; $l++) {
                $ln++;
                $lesson = $course->lessons()->create([
                    'section_id' => $section->id, 'title' => '[Lesson title]', 'slug' => 'lesson-'.$ln, 'sort' => ++$sort,
                    'body' => '<p>[Lesson content to be supplied by ACPM]</p><h3>[Sub-heading]</h3><p>[Lesson content]</p><ul><li>[Key point]</li><li>[Key point]</li><li>[Key point]</li></ul>',
                    'duration_label' => '[mm:ss]', 'is_preview' => $ln === 1,
                    'materials' => $ln === 1 ? [['name' => '[Resource name]', 'path' => 'materials/demo-resource.pdf']] : [],
                ]);
                if ($ln === 2) {
                    $lesson->topics()->create(['title' => '[Topic title]', 'slug' => 'topic-1', 'body' => '<p>[Topic content]</p>', 'sort' => 1]);
                    $lesson->topics()->create(['title' => '[Topic title]', 'slug' => 'topic-2', 'body' => '<p>[Topic content]</p>', 'sort' => 2]);
                }
            }
            if ($s === 1 && $sections > 1) {
                $quiz = Quiz::create(['course_id' => $course->id, 'section_id' => $section->id, 'lesson_id' => $lesson->id, 'title' => 'Knowledge check', 'slug' => 'knowledge-check', 'pass_percent' => 60, 'show_feedback' => true, 'required_for_completion' => true, 'sort' => ++$sort]);
                $this->questions($quiz, ['single', 'true_false']);
            }
        }
        if ($sections > 1) {
            $final = Quiz::create(['course_id' => $course->id, 'title' => 'Final assessment', 'slug' => 'final-assessment', 'description' => '[Assessment instructions]', 'pass_percent' => 70, 'time_limit_seconds' => 1200, 'max_attempts' => 3, 'show_feedback' => true, 'show_correct_answers' => true, 'required_for_completion' => true, 'sort' => ++$sort]);
            $this->questions($final, ['single', 'multiple', 'true_false', 'fill_blank', 'sorting', 'matching', $course->slug === 'programme-11' ? 'essay' : 'single']);
        }
        Storage::disk('local')->put('materials/demo-resource.pdf', $this->tinyPdf());
    }

    protected function questions(Quiz $quiz, array $types): void
    {
        foreach ($types as $i => $type) {
            $q = $quiz->questions()->create(['type' => $type, 'prompt' => '<p>[Question text]</p>', 'points' => $type === 'essay' ? 5 : 1, 'explanation' => '[Explanation]', 'sort' => $i + 1]);
            $answers = match ($type) {
                'single' => [['[Answer A]', true], ['[Answer B]', false], ['[Answer C]', false], ['[Answer D]', false]],
                'multiple' => [['[Answer A]', true], ['[Answer B]', true], ['[Answer C]', false], ['[Answer D]', false]],
                'true_false' => [['True', true], ['False', false]],
                'fill_blank' => [['[accepted answer]', true]],
                'sorting' => [['[Step 1]', true], ['[Step 2]', true], ['[Step 3]', true], ['[Step 4]', true]],
                'matching' => [['[Item 1]', true, '[Match 1]'], ['[Item 2]', true, '[Match 2]'], ['[Item 3]', true, '[Match 3]']],
                default => [],
            };
            foreach ($answers as $k => $a) {
                Answer::create(['question_id' => $q->id, 'text' => $a[0], 'is_correct' => $a[1], 'match_key' => $a[2] ?? null, 'sort' => $k + 1, 'sort_position' => $k + 1]);
            }
        }
    }

    protected function advance(ProgressService $progress, Enrolment $e, float $share): void
    {
        $steps = $e->course->steps()->values();
        $count = (int) round($steps->count() * $share);
        foreach ($steps->take($count) as $step) {
            if ($step instanceof Quiz) {
                QuizAttempt::create(['quiz_id' => $step->id, 'user_id' => $e->user_id, 'question_ids' => [], 'started_at' => now()->subDays(3), 'submitted_at' => now()->subDays(3)->addMinutes(9), 'score' => 9, 'max_score' => 10, 'percent' => 90, 'passed' => true, 'status' => 'graded', 'answers' => [], 'results' => []]);
            }
            $progress->markComplete($e->fresh(), $step, true);
        }
        if ($count && $count < $steps->count()) {
            $next = $steps[$count];
            $e->forceFill(['last_step_type' => $next->stepType(), 'last_step_id' => $next->id])->save();
        }
    }

    protected function order(User $u, Course $course, Carbon $at, Enrolment $e): void
    {
        if (! $course->price_cents) {
            return;
        }
        $product = Product::where('course_id', $course->id)->first();
        $total = $u->is_member && $course->member_price_cents ? $course->member_price_cents : $course->price_cents;
        $num = 'ACPM-'.$at->format('Y').'-'.(++$this->orderSeq);
        $order = Order::firstOrCreate(['number' => $num], [
            'user_id' => $u->id, 'status' => 'paid', 'subtotal_cents' => $total, 'discount_cents' => 0, 'vat_cents' => Money::vatFromInclusive($total), 'total_cents' => $total,
            'currency' => 'ZAR', 'gateway' => ['payfast', 'payfast', 'eft', 'yoco'][mt_rand(0, 3)], 'gateway_ref' => 'DEMO'.mt_rand(100000, 999999), 'paid_at' => $at,
            'invoice_number' => 'INV-'.$at->format('Y').'-'.$this->orderSeq, 'billing' => ['name' => $u->name, 'email' => $u->email, 'company' => $u->company],
            'created_at' => $at, 'updated_at' => $at,
        ]);
        $order->items()->firstOrCreate(['product_id' => $product?->id], ['name' => $course->title, 'quantity' => 1, 'unit_price_cents' => $total, 'total_cents' => $total]);
        $e->forceFill(['order_id' => $order->id])->save();
    }

    protected function tinyPdf(): string
    {
        return "%PDF-1.4\n1 0 obj<</Type/Catalog/Pages 2 0 R>>endobj\n2 0 obj<</Type/Pages/Kids[3 0 R]/Count 1>>endobj\n3 0 obj<</Type/Page/Parent 2 0 R/MediaBox[0 0 595 842]/Contents 4 0 R/Resources<</Font<</F1 5 0 R>>>>>>endobj\n4 0 obj<</Length 58>>stream\nBT /F1 18 Tf 72 760 Td ([Resource content to be supplied]) Tj ET\nendstream\nendobj\n5 0 obj<</Type/Font/Subtype/Type1/BaseFont/Helvetica>>endobj\ntrailer<</Root 1 0 R>>\n%%EOF\n";
    }
}
