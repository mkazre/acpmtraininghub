<?php

namespace App\Http\Controllers;

use App\Models\ContentAccessLog;
use App\Models\Course;
use App\Models\Lesson;
use App\Models\Topic;
use App\Services\EnrolmentService;
use App\Services\MaterialPages;
use App\Services\ProgrammeSessions;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\URL;

/** Learner side of "view online only" materials. Links are signed, expire, and belong to one account. */
class MaterialViewController extends Controller
{
    public function __construct(protected MaterialPages $pages, protected EnrolmentService $enrolments) {}

    /** Page count, size and short-lived page links for the flipbook. */
    public function manifest(Request $request, string $type, int $id, int $index)
    {
        [$path, $name, $course] = $this->authorise($request, $type, $id, $index);
        $meta = $this->pages->meta($path);
        if ($meta['status'] !== 'ready') {
            return response()->json(['status' => $meta['status']])->header('Cache-Control', 'private, no-store');
        }

        ContentAccessLog::record('material_view', $course->slug.' / '.$name);
        $until = now()->addHours(2);
        $params = ['type' => $type, 'id' => $id, 'index' => $index, 'u' => (int) $request->user()?->id, 'k' => $request->query('k')];

        return response()->json([
            'status' => 'ready',
            'width' => $meta['width'],
            'height' => $meta['height'],
            'pages' => collect(range(1, $meta['pages']))->map(fn ($n) => URL::temporarySignedRoute('materials.page', $until, $params + ['page' => $n]))->all(),
        ])->header('Cache-Control', 'private, no-store');
    }

    public function page(Request $request, string $type, int $id, int $index, int $page)
    {
        [$path] = $this->authorise($request, $type, $id, $index);
        $meta = $this->pages->meta($path);
        abort_unless($meta['status'] === 'ready' && $page >= 1 && $page <= $meta['pages'], 404);

        return response($this->pages->stampedPage($path, $page, $request->user()), 200, [
            'Content-Type' => 'image/jpeg',
            'Content-Disposition' => 'inline',
            'Cache-Control' => 'private, no-store',
            'X-Robots-Tag' => 'noindex, noimageindex',
        ]);
    }

    /** @return array{0: string, 1: string, 2: Course} */
    protected function authorise(Request $request, string $type, int $id, int $index): array
    {
        // Only the flipbook sends this header, so opening a link in a browser tab does not work
        abort_unless($request->header('X-Flipbook') === '1', 403);
        abort_unless((int) $request->query('u') === (int) $request->user()?->id, 403);

        $step = $type === 'topic' ? Topic::findOrFail($id) : Lesson::findOrFail($id);
        $course = $step->getCourse();
        $preview = $step instanceof Lesson && $step->is_preview;
        $gate = $step instanceof Lesson ? app(ProgrammeSessions::class)->lessonGate($request->user(), $step) : null;
        abort_unless($gate ? $gate[0] : ($preview || $this->enrolments->canAccess($request->user(), $course)), 403);

        $m = array_values($step->materials ?? [])[$index] ?? abort(404);
        // The list may have been changed since the lesson page was opened
        $forced = $step instanceof Lesson && app(ProgrammeSessions::class)->recordingsViewOnly($step);
        abort_unless((MaterialPages::isViewOnly($m) || $forced) && MaterialPages::key($m['path'] ?? '') === $request->query('k'), 404);

        return [$m['path'], $m['name'] ?? 'Material', $course];
    }
}
