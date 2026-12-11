<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Certificate;
use App\Models\Course;
use App\Models\CpdEntry;
use App\Models\Enrolment;
use App\Models\User;
use App\Services\EnrolmentService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;

/**
 * REST API v1 for integrations (e.g. ACPM's membership system). Personal data is only
 * returned for an exact email lookup, never listed in bulk (POPIA).
 */
class V1Controller extends Controller
{
    public function courses(Request $request): JsonResponse
    {
        $courses = Course::published()->with('category')->orderBy('sort')->orderBy('title')
            ->when($request->query('category'), fn ($q, $c) => $q->whereHas('category', fn ($w) => $w->where('slug', $c)))
            ->paginate(min((int) $request->query('per_page', 50), 100));

        return response()->json($courses->through(fn (Course $c) => $this->courseData($c)));
    }

    public function course(string $slug): JsonResponse
    {
        $model = Course::published()->with('category')->where('slug', $slug)->first();

        return $model ? response()->json(['data' => $this->courseData($model)]) : response()->json(['message' => 'Programme not found.'], 404);
    }

    private function courseData(Course $course): array
    {
        return [
            'id' => $course->id,
            'slug' => $course->slug,
            'title' => $course->title,
            'summary' => $course->summary,
            'category' => $course->category?->name,
            'format' => $course->format,
            'cpd_credits' => (float) $course->cpd_credits,
            'price_cents' => (int) $course->price_cents,
            'sale_price_cents' => $course->sale_price_cents !== null ? (int) $course->sale_price_cents : null,
            'is_free' => $course->isFree(),
            'duration' => $course->duration_label,
            'url' => route('courses.show', $course),
        ];
    }

    public function user(Request $request): JsonResponse
    {
        $user = $this->findUser($request);

        return $user ? response()->json(['data' => $this->userData($user)]) : response()->json(['message' => 'User not found.'], 404);
    }

    public function enrolments(Request $request): JsonResponse
    {
        $user = $this->findUser($request);
        if (! $user) {
            return response()->json(['message' => 'User not found.'], 404);
        }
        $rows = Enrolment::with('course')->where('user_id', $user->id)
            ->when($request->query('course'), fn ($q, $slug) => $q->whereHas('course', fn ($w) => $w->where('slug', $slug)))
            ->get()->map(fn (Enrolment $e) => $this->enrolmentData($e));

        return response()->json(['data' => $rows]);
    }

    public function enrol(Request $request, EnrolmentService $service): JsonResponse
    {
        $data = $request->validate([
            'email' => ['required', 'email', 'max:255'],
            'course' => ['required', 'string', 'exists:courses,slug'],
            'first_name' => ['nullable', 'string', 'max:100'],
            'last_name' => ['nullable', 'string', 'max:100'],
            'send_welcome' => ['nullable', 'boolean'],
        ]);

        $user = User::where('email', Str::lower($data['email']))->first();
        $created = false;
        if (! $user) {
            $first = $data['first_name'] ?? '';
            $last = $data['last_name'] ?? '';
            $user = User::create([
                'email' => Str::lower($data['email']),
                'first_name' => $first,
                'last_name' => $last,
                'name' => trim("$first $last") ?: $data['email'],
                'password' => Str::random(40),
            ]);
            $user->assignRole('learner');
            $created = true;
            if ($data['send_welcome'] ?? true) {
                Password::sendResetLink(['email' => $user->email]); // lets them set a password
            }
        }

        $enrolment = $service->enrol($user, Course::where('slug', $data['course'])->firstOrFail(), 'import');

        return response()->json(['data' => $this->enrolmentData($enrolment->load('course')), 'user_created' => $created], $created ? 201 : 200);
    }

    public function certificate(string $number): JsonResponse
    {
        $c = Certificate::where('number', $number)->first();
        if (! $c) {
            return response()->json(['message' => 'Certificate not found.'], 404);
        }

        return response()->json(['data' => [
            'number' => $c->number,
            'valid' => $c->revoked_at === null,
            'recipient' => $c->recipient_name,
            'programme' => $c->course_title,
            'cpd_credits' => (float) $c->cpd_credits,
            'issued_at' => $c->issued_at?->toIso8601String(),
            'revoked_at' => $c->revoked_at?->toIso8601String(),
            'verify_url' => route('certificates.verify', $c->number),
        ]]);
    }

    public function cpd(Request $request): JsonResponse
    {
        $user = $this->findUser($request);
        if (! $user) {
            return response()->json(['message' => 'User not found.'], 404);
        }
        $year = (int) $request->query('year', now()->year);
        $entries = CpdEntry::where('user_id', $user->id)->where('cycle_year', $year)->orderBy('awarded_at')->get();

        return response()->json([
            'data' => $entries->map(fn (CpdEntry $e) => [
                'credits' => (float) $e->credits,
                'source' => $e->source,
                'description' => $e->description,
                'awarded_at' => $e->awarded_at?->toIso8601String(),
            ]),
            'year' => $year,
            'total_credits' => (float) $entries->sum('credits'),
        ]);
    }

    private function findUser(Request $request): ?User
    {
        $request->validate(['email' => ['required', 'email']]);

        return User::where('email', Str::lower($request->query('email')))->first();
    }

    private function userData(User $u): array
    {
        return [
            'id' => $u->id,
            'email' => $u->email,
            'first_name' => $u->first_name,
            'last_name' => $u->last_name,
            'member_no' => $u->member_no,
            'company' => $u->company,
            'created_at' => $u->created_at?->toIso8601String(),
        ];
    }

    private function enrolmentData(Enrolment $e): array
    {
        return [
            'id' => $e->id,
            'course' => $e->course?->slug,
            'course_title' => $e->course?->title,
            'source' => $e->source,
            'progress_percent' => (int) $e->progress_percent,
            'enrolled_at' => $e->enrolled_at?->toIso8601String(),
            'completed_at' => $e->completed_at?->toIso8601String(),
            'expires_at' => $e->expires_at?->toIso8601String(),
        ];
    }
}
