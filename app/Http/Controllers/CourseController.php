<?php

namespace App\Http\Controllers;

use App\Models\Course;
use App\Models\CourseCategory;
use App\Models\Review;
use App\Models\Webhook;
use App\Services\AccessService;
use App\Services\EnrolmentService;
use App\Services\ProgressService;
use Illuminate\Http\Request;

class CourseController extends Controller
{
    public function __construct(protected EnrolmentService $enrolments, protected ProgressService $progress) {}

    public function index(?CourseCategory $category = null)
    {
        return view('courses.index', ['category' => $category]);
    }

    public function show(Request $request, Course $course)
    {
        $preview = $request->user()?->hasAnyRole(['admin', 'editor', 'facilitator']);
        abort_unless($course->status === 'published' || $preview, 404);

        $course->load(['category', 'facilitator', 'sections', 'lessons.topics', 'lessons.quizzes.questions', 'quizzes.questions', 'prerequisites', 'bundledCourses.category']);
        $user = $request->user();
        $enrolment = $this->enrolments->enrolment($user, $course);
        $outline = $this->progress->outline($course, $enrolment);

        $reviews = $course->reviews()->where('is_approved', true)->with('user')->limit(6)->get();
        $related = Course::published()->where('id', '!=', $course->id)->where('category_id', $course->category_id)->with('category')->orderBy('sort')->orderByDesc('published_at')->limit(3)->get();

        return view('courses.show', [
            'course' => $course,
            'enrolment' => $enrolment,
            'outline' => $outline,
            'grant' => $enrolment?->isActive() ? null : app(AccessService::class)->grantFor($user, $course),
            'missingPrereqs' => $this->enrolments->missingPrerequisites($user, $course),
            'nextSession' => $course->nextLiveSession(),
            'rating' => $course->ratingSummary(),
            'reviews' => $reviews,
            'myReview' => $user ? Review::where('user_id', $user->id)->where('course_id', $course->id)->first() : null,
            'related' => $related,
            'inWishlist' => $user ? $user->wishlist()->whereKey($course->id)->exists() : false,
            'announcements' => $enrolment ? $course->announcements()->limit(3)->get() : collect(),
            'resume' => $enrolment ? $this->progress->resumeStep($course, $enrolment) : null,
        ]);
    }

    public function enrol(Request $request, Course $course)
    {
        $user = $request->user();
        if ($this->enrolments->canAccess($user, $course) && $this->enrolments->enrolment($user, $course)) {
            return redirect()->route('courses.resume', $course);
        }
        if ($missing = $this->enrolments->missingPrerequisites($user, $course)->first()) {
            return back()->with('error', 'Complete “'.$missing->title.'” before enrolling in this programme.');
        }
        if ($course->enrolForm?->neededFrom($user)) {
            return redirect()->route('forms.show', ['form' => $course->enrolForm->slug, 'for' => $course->slug]);
        }
        if ($course->isPurchasable()) {
            return redirect()->route('cart.add-course', $course);
        }
        if ($course->access_mode === 'closed') {
            return back()->with('info', 'Enrolment in this programme is by invitation. Contact the ACPM office to be added.');
        }

        $this->enrolments->enrol($user, $course, 'free');
        Webhook::dispatchEvent('enrolment.created', ['user' => $user->email, 'course' => $course->slug]);

        return redirect()->route('courses.resume', $course)->with('success', 'You are enrolled. Welcome to '.$course->title.'!');
    }

    public function wishlist(Request $request, Course $course)
    {
        $result = $request->user()->wishlist()->toggle($course->id);
        $added = ! empty($result['attached']);

        if ($request->wantsJson()) {
            return response()->json(['saved' => $added]);
        }

        return back()->with('success', $added ? 'Saved to your wishlist.' : 'Removed from your wishlist.');
    }

    public function review(Request $request, Course $course)
    {
        $user = $request->user();
        $enrolment = $this->enrolments->enrolment($user, $course);
        abort_unless($enrolment && $enrolment->progress_percent >= 50, 403, 'You can review a programme once you are at least halfway through.');

        $data = $request->validate([
            'rating' => 'required|integer|min:1|max:5',
            'title' => 'nullable|string|max:120',
            'body' => 'nullable|string|max:3000',
        ]);
        Review::updateOrCreate(
            ['user_id' => $user->id, 'course_id' => $course->id],
            $data + ['is_approved' => (bool) setting('auto_approve_reviews', false)]
        );

        return back()->with('success', setting('auto_approve_reviews', false) ? 'Thanks for your review!' : 'Thanks! Your review will appear once it has been approved.');
    }
}
