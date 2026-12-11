<?php

namespace App\Http\Controllers;

use App\Models\Post;
use App\Models\Term;
use Illuminate\Http\Request;

class InsightController extends Controller
{
    public function index(Request $request, ?Term $term = null)
    {
        $q = Post::published()->with(['categories', 'author'])->latest('published_at');
        if ($term) {
            $q->whereHas('terms', fn ($t) => $t->whereKey($term->id));
        }
        if ($s = $request->query('q')) {
            $q->where(fn ($w) => $w->where('title', 'like', "%{$s}%")->orWhere('excerpt', 'like', "%{$s}%"));
        }
        $posts = $q->paginate(9)->withQueryString();

        return view('insights.index', [
            'posts' => $posts,
            'featured' => ! $term && ! $s && $posts->currentPage() === 1 ? $posts->first() : null,
            'term' => $term,
            'categories' => Term::where('taxonomy', 'post_category')->withCount(['posts' => fn ($p) => $p->published()])->orderBy('name')->get(),
        ]);
    }

    public function show(Request $request, Post $post)
    {
        $preview = $request->user()?->hasAnyRole(['admin', 'editor']);
        abort_unless($post->status === 'published' && (! $post->published_at || $post->published_at->isPast()) || $preview, 404);
        $post->load(['categories', 'tags', 'author']);

        return view('insights.show', [
            'post' => $post,
            'related' => Post::published()->whereKeyNot($post->id)
                ->whereHas('categories', fn ($c) => $c->whereIn('terms.id', $post->categories->pluck('id')))
                ->latest('published_at')->limit(3)->get(),
        ]);
    }
}
