<?php

namespace App\Http\Controllers;

use App\Models\Assignment;
use App\Models\ContentAccessLog;
use App\Models\Course;
use App\Models\Lesson;
use App\Models\Quiz;
use App\Models\Topic;
use App\Services\Bunny\LocalCopy;
use App\Services\EnrolmentService;
use App\Services\MaterialPages;
use App\Services\PdfStamper;
use App\Services\ProgrammeSessions;
use App\Services\ProgressService;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;

class LearnController extends Controller
{
    public function __construct(protected EnrolmentService $enrolments, protected ProgressService $progress) {}

    public function resume(Course $course)
    {
        $enrolment = $this->enrolments->enrolment(auth()->user(), $course);
        $step = $this->progress->resumeStep($course, $enrolment);

        return $step ? redirect($step->stepUrl()) : redirect()->route('courses.show', $course);
    }

    public function lesson(Request $request, Course $course, Lesson $lesson)
    {
        abort_unless($lesson->course_id === $course->id, 404);

        return $this->showStep($request, $course, $lesson);
    }

    public function topic(Request $request, Course $course, Lesson $lesson, Topic $topic)
    {
        abort_unless($lesson->course_id === $course->id && $topic->lesson_id === $lesson->id, 404);

        return $this->showStep($request, $course, $topic);
    }

    public function quiz(Request $request, Course $course, Quiz $quiz)
    {
        abort_unless($quiz->course_id === $course->id, 404);

        return $this->showStep($request, $course, $quiz);
    }

    protected function showStep(Request $request, Course $course, Model $step)
    {
        $user = $request->user();
        $isPreviewLesson = $step instanceof Lesson && $step->is_preview;
        // a past session's recording follows the programme's recording rule, not enrolment
        if ($step instanceof Lesson && ($gate = app(ProgrammeSessions::class)->lessonGate($user, $step))) {
            if (! $gate[0]) {
                return $user ? redirect()->route('courses.show', $course)->with('info', $gate[1]) : redirect()->guest(route('login'))->with('info', $gate[1]);
            }
            $isPreviewLesson = true;
        }

        if (! $this->enrolments->canAccess($user, $course) && ! $isPreviewLesson) {
            if (! $user) {
                return redirect()->guest(route('login'))->with('info', 'Please log in to continue.');
            }

            return redirect()->route('courses.show', $course)->with('info', 'Enrol in this programme to open its lessons.');
        }

        $enrolment = $this->enrolments->enrolment($user, $course);
        $staff = $user?->hasAnyRole(['admin', 'editor', 'facilitator']);

        // Find the step instance from the course's ordered steps so relations are shared
        $steps = $course->steps();
        $current = $steps->first(fn ($s) => $s->stepKey() === $step->stepKey()) ?? $step;
        $index = $steps->search(fn ($s) => $s->stepKey() === $current->stepKey());

        if ($enrolment && ! $staff && ($lock = $this->progress->lockReason($course, $enrolment, $current))) {
            $target = $this->progress->resumeStep($course, $enrolment);

            return redirect($target && $target->stepKey() !== $current->stepKey() ? $target->stepUrl() : route('courses.show', $course))->with('warning', $lock);
        }

        $progressRow = $enrolment ? $this->progress->touch($enrolment, $current) : null;
        $outline = $this->progress->outline($course, $enrolment, $current);

        // Position labels: MODULE n · LESSON x OF y
        $lesson = $current instanceof Lesson ? $current : ($current instanceof Topic ? $current->lesson : $current->lesson);
        $sectionId = $lesson?->section_id ?? ($current->section_id ?? null);
        $sectionIndex = $course->sections->search(fn ($s) => $s->id === $sectionId);
        $sectionLessons = $course->lessons->where('section_id', $sectionId)->sortBy('sort')->values();
        $lessonPos = $lesson ? $sectionLessons->search(fn ($l) => $l->id === $lesson->id) : false;

        $prev = $index > 0 ? $steps[$index - 1] : null;
        $next = $index !== false && $index < $steps->count() - 1 ? $steps[$index + 1] : null;

        $forceViewOnly = $current instanceof Lesson && app(ProgrammeSessions::class)->recordingsViewOnly($current);
        $materials = collect($current->materials ?? [])->values()->map(function ($m, $i) use ($current, $user, $forceViewOnly) {
            $params = ['type' => $current->stepType(), 'id' => $current->id, 'index' => $i];
            $viewOnly = MaterialPages::isViewOnly($m) || $forceViewOnly;

            return [
                'name' => $m['name'] ?? basename($m['path'] ?? 'File'),
                'view_only' => $viewOnly,
                'size' => ! $viewOnly && isset($m['path']) && Storage::disk('local')->exists($m['path']) ? Storage::disk('local')->size($m['path']) : null,
                'url' => $viewOnly
                    ? URL::temporarySignedRoute('materials.view', now()->addHours(12), $params + ['u' => (int) $user?->id, 'k' => MaterialPages::key($m['path'] ?? '')])
                    : URL::temporarySignedRoute('materials.download', now()->addMinutes(30), $params),
            ];
        });

        return view('learn.step', [
            'course' => $course,
            'step' => $current,
            'enrolment' => $enrolment,
            'outline' => $outline,
            'prev' => $prev,
            'next' => $next,
            'progressRow' => $progressRow,
            'sectionNumber' => $sectionIndex !== false ? $sectionIndex + 1 : null,
            'sectionTitle' => $sectionIndex !== false ? $course->sections[$sectionIndex]->title : null,
            'lessonNumber' => $lessonPos !== false ? $lessonPos + 1 : null,
            'lessonTotal' => $sectionLessons->count(),
            'materials' => $materials,
            'assignments' => ($current instanceof Lesson && $current->assignment_enabled && $user) ? $current->assignments()->where('user_id', $user->id)->with('comments.user')->latest()->get() : collect(),
            'blocker' => $enrolment ? $this->progress->completionBlocker($enrolment, $current) : null,
            'isComplete' => (bool) $progressRow?->completed_at,
        ]);
    }

    public function videoProgress(Request $request)
    {
        $data = $request->validate([
            'type' => 'required|in:lesson,topic',
            'id' => 'required|integer',
            'position' => 'required|integer|min:0',
            'duration' => 'nullable|integer|min:0',
            'ended' => 'boolean',
        ]);
        $step = $data['type'] === 'lesson' ? Lesson::findOrFail($data['id']) : Topic::findOrFail($data['id']);
        $course = $step->getCourse();
        $enrolment = $this->enrolments->enrolment($request->user(), $course);
        abort_unless($enrolment, 403);

        // Server-side plausibility: "ended" only counts if position is near the known duration
        $ended = (bool) ($data['ended'] ?? false);
        $duration = $data['duration'] ?? $step->video_duration_seconds ?? null;
        if ($ended && $duration && $data['position'] < $duration * 0.9) {
            $ended = false;
        }
        if ($duration && $step instanceof Lesson && ! $step->video_duration_seconds) {
            $step->forceFill(['video_duration_seconds' => $duration])->saveQuietly();
        }

        $p = $this->progress->saveVideoPosition($enrolment, $step, $data['position'], $ended);

        return response()->json(['ok' => true, 'video_completed' => $p->video_completed, 'blocker' => $this->progress->completionBlocker($enrolment, $step)]);
    }

    public function material(Request $request, string $type, int $id, int $index)
    {
        $step = match ($type) {
            'lesson' => Lesson::findOrFail($id),
            'topic' => Topic::findOrFail($id),
            default => abort(404),
        };
        $course = $step->getCourse();
        $gate = $step instanceof Lesson ? app(ProgrammeSessions::class)->lessonGate($request->user(), $step) : null;
        abort_unless($gate ? $gate[0] : $this->enrolments->canAccess($request->user(), $course), 403);

        $m = array_values($step->materials ?? [])[$index] ?? abort(404);
        abort_if(MaterialPages::isViewOnly($m) || ($gate && app(ProgrammeSessions::class)->recordingsViewOnly($step)), 403, 'This material can only be viewed online.');
        $path = $m['path'] ?? abort(404);
        ContentAccessLog::record('material_download', $course->slug.' / '.($m['name'] ?? $path));

        $disk = Storage::disk('local')->exists($path) ? 'local' : 'public';
        abort_unless(Storage::disk($disk)->exists($path), 404);

        // Stamp PDFs with the learner's identity when protection is on
        if (setting('protect_stamp_pdfs', true) && str_ends_with(strtolower($path), '.pdf') && $request->user()) {
            $stamped = app(PdfStamper::class)->stamp(LocalCopy::path($disk, $path), $request->user());
            if ($stamped) {
                return response()->download($stamped, $m['name'] ?? basename($path))->deleteFileAfterSend();
            }
        }

        return Storage::disk($disk)->download($path, $m['name'] ?? basename($path));
    }

    public function uploadAssignment(Request $request, Lesson $lesson)
    {
        abort_unless($lesson->assignment_enabled, 404);
        $user = $request->user();
        abort_unless($this->enrolments->canAccess($user, $lesson->course), 403);

        $request->validate([
            'file' => 'required|file|max:20480|mimes:pdf,doc,docx,xls,xlsx,ppt,pptx,jpg,jpeg,png,zip,txt',
            'comment' => 'nullable|string|max:2000',
        ]);
        $file = $request->file('file');
        $path = $file->store('assignments/'.$lesson->id, 'local');

        $assignment = Assignment::create([
            'lesson_id' => $lesson->id,
            'user_id' => $user->id,
            'file_path' => $path,
            'original_name' => $file->getClientOriginalName(),
            'status' => $lesson->assignment_auto_approve ? 'approved' : 'pending',
        ]);
        if ($request->filled('comment')) {
            $assignment->comments()->create(['user_id' => $user->id, 'body' => $request->input('comment')]);
        }

        if ($lesson->assignment_auto_approve) {
            $enrolment = $this->enrolments->enrolment($user, $lesson->course);
            $enrolment && $this->progress->markComplete($enrolment, $lesson);
        }

        return back()->with('success', $lesson->assignment_auto_approve ? 'Assignment uploaded and approved.' : 'Assignment uploaded. A facilitator will review it shortly.');
    }

    public function assignmentFile(Request $request, Assignment $assignment)
    {
        $u = $request->user();
        abort_unless($assignment->user_id === $u->id || $u->hasAnyRole(['admin', 'facilitator', 'editor']), 403);

        return Storage::disk('local')->download($assignment->file_path, $assignment->original_name);
    }
}
