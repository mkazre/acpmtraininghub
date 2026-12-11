<?php

namespace App\Http\Controllers;

use App\Models\Course;
use App\Models\Lesson;
use App\Models\Page;
use App\Models\Post;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

class SearchController extends Controller
{
    public function index(Request $request)
    {
        $q = trim((string) $request->query('q'));

        return view('search.index', ['q' => $q, 'results' => $q ? $this->search($q, 50) : collect()]);
    }

    public function json(Request $request)
    {
        $q = trim((string) $request->query('q'));

        return response()->json(['results' => strlen($q) >= 2 ? $this->search($q, 12)->values() : []]);
    }

    protected function search(string $q, int $limit): Collection
    {
        $like = '%'.str_replace(['%', '_'], ['\%', '\_'], $q).'%';
        $out = collect();

        Course::published()->with('category')->where(fn ($w) => $w->where('title', 'like', $like)->orWhere('summary', 'like', $like)->orWhere('description', 'like', $like))
            ->orderByRaw('CASE WHEN title LIKE ? THEN 0 ELSE 1 END', [$like])->limit($limit)->get()
            ->each(fn ($c) => $out->push(['type' => 'Programme', 'title' => $c->title, 'meta' => trim(($c->category?->name ?? '').' · '.$c->cpd_label.' · '.$c->price_label, ' ·'), 'url' => route('courses.show', $c), 'excerpt' => Str::limit(strip_tags((string) $c->summary), 180)]));

        Post::published()->where(fn ($w) => $w->where('title', 'like', $like)->orWhere('excerpt', 'like', $like)->orWhere('body', 'like', $like))
            ->latest('published_at')->limit($limit)->get()
            ->each(fn ($p) => $out->push(['type' => 'Insight', 'title' => $p->title, 'meta' => $p->published_at?->format('j M Y'), 'url' => route('insights.show', $p), 'excerpt' => Str::limit(strip_tags((string) ($p->excerpt ?: $p->body)), 180)]));

        Page::published()->where('noindex', false)->where(fn ($w) => $w->where('title', 'like', $like)->orWhere('html', 'like', $like)->orWhere('body', 'like', $like))
            ->limit($limit)->get()
            ->each(fn ($p) => $out->push(['type' => 'Page', 'title' => $p->title, 'meta' => '/'.$p->path, 'url' => $p->url, 'excerpt' => Str::limit(trim(preg_replace('/\s+/', ' ', strip_tags((string) ($p->html ?: $p->body)))), 180)]));

        // Learners can also find lessons inside their own programmes
        if ($user = auth()->user()) {
            $courseIds = $user->enrolments()->pluck('course_id');
            Lesson::with('course')->whereIn('course_id', $courseIds)->where('title', 'like', $like)->limit(8)->get()
                ->each(fn ($l) => $out->push(['type' => 'Lesson', 'title' => $l->title, 'meta' => $l->course->title, 'url' => route('lessons.show', [$l->course, $l]), 'excerpt' => null]));
        }

        return $out->take($limit);
    }
}
