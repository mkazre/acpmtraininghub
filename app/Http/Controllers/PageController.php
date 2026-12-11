<?php

namespace App\Http\Controllers;

use App\Models\Page;
use App\Services\PageRenderer;
use Illuminate\Http\Request;

class PageController extends Controller
{
    public function __construct(protected PageRenderer $renderer) {}

    public function home(Request $request)
    {
        $page = Page::where('slug', 'home')->whereNull('parent_id')->published()->first();

        return $page ? $this->render($page, $request, 'home') : view('pages.home-fallback');
    }

    public function contact(Request $request)
    {
        $page = Page::where('slug', 'contact-us')->published()->first();
        abort_unless($page, 404);

        return $this->render($page, $request, 'contact-us');
    }

    public function show(Request $request, string $path)
    {
        $segments = array_values(array_filter(explode('/', trim($path, '/'))));
        $page = null;
        $parentId = null;
        foreach ($segments as $slug) {
            $page = Page::where('slug', $slug)->where('parent_id', $parentId)->first();
            if (! $page) {
                break;
            }
            $parentId = $page->id;
        }

        $preview = $request->boolean('preview') && $request->user()?->hasAnyRole(['admin', 'editor']);
        if (! $page || (! $preview && ! Page::whereKey($page->id)->published()->exists())) {
            abort(404);
        }

        return $this->render($page, $request, $page->slug, $preview);
    }

    protected function render(Page $page, Request $request, ?string $active = null, bool $preview = false)
    {
        // Visibility rules (all / guests / logged-in / roles)
        $vis = $page->visibility ?? [];
        $audience = $vis['audience'] ?? 'all';
        if ($audience === 'auth' && ! $request->user()) {
            return redirect()->guest(route('login'));
        }
        if ($audience === 'guests' && $request->user()) {
            return redirect()->route('my-learning');
        }
        if (! empty($vis['roles']) && ! $request->user()?->hasAnyRole($vis['roles'])) {
            abort(403);
        }

        $html = $page->layout === 'rich'
            ? null
            : $this->renderer->render($page->html);

        return view('pages.show', [
            'page' => $page,
            'html' => $html,
            'active' => $active,
            'preview' => $preview,
        ]);
    }
}
