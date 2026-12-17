<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\MaterialPages;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;

/** Used by the staff browser that turns view-only files into page images. */
class MaterialPagesController extends Controller
{
    public function __construct(protected MaterialPages $pages) {}

    /** Hands out the next file to prepare; a claim stops two tabs from doing the same one. */
    public function next(Request $request)
    {
        $owner = $request->validate(['owner' => 'required|string|max:60'])['owner'];
        $pending = $this->pages->pending();
        foreach ($pending as $key => $item) {
            $claim = 'material-pages:'.$key;
            if (! Cache::add($claim, $owner, 180) && Cache::get($claim) !== $owner) {
                continue;
            }

            return response()->json([
                'key' => $key,
                'name' => $item['name'],
                'ext' => strtolower(pathinfo($item['path'], PATHINFO_EXTENSION)),
                'done' => $this->pages->storedPages($item['path']),
                'remaining' => count($pending),
            ]);
        }

        return response()->json(['key' => null, 'remaining' => count($pending)]);
    }

    public function source(string $key)
    {
        return Storage::disk('local')->response($this->path($key), null, ['Cache-Control' => 'private, no-store', 'Content-Type' => 'application/octet-stream']);
    }

    public function store(Request $request, string $key, int $page)
    {
        $path = $this->path($key);
        abort_unless($page >= 1 && $page <= MaterialPages::MAX_PAGES, 422);
        $data = $request->validate(['owner' => 'required|string|max:60', 'image' => 'required|file|mimetypes:image/jpeg|max:8192']);
        abort_unless(Cache::get('material-pages:'.$key, $data['owner']) === $data['owner'], 409);
        Cache::put('material-pages:'.$key, $data['owner'], 180);

        $file = $this->pages->pageFile($path, $page);
        Storage::disk('local')->putFileAs(dirname($file), $request->file('image'), basename($file));

        return response()->json(['ok' => true]);
    }

    public function finish(Request $request, string $key)
    {
        $path = $this->path($key);
        $data = $request->validate(['pages' => 'required|integer|min:1|max:'.MaterialPages::MAX_PAGES]);
        abort_unless($this->pages->storedPages($path) >= $data['pages'], 422);
        [$w, $h] = getimagesizefromstring((string) Storage::disk('local')->get($this->pages->pageFile($path, 1)));
        $this->pages->writeMeta($path, ['status' => 'ready', 'pages' => (int) $data['pages'], 'width' => $w, 'height' => $h]);
        Cache::forget('material-pages:'.$key);

        return response()->json(['ok' => true]);
    }

    public function fail(Request $request, string $key)
    {
        $this->pages->writeMeta($this->path($key), ['status' => 'failed', 'error' => substr((string) $request->input('error'), 0, 300)]);
        Cache::forget('material-pages:'.$key);

        return response()->json(['ok' => true]);
    }

    protected function path(string $key): string
    {
        return $this->pages->pending()[$key]['path'] ?? abort(404);
    }
}
