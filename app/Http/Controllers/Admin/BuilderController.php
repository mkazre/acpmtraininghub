<?php

namespace App\Http\Controllers\Admin;

use App\Filament\Resources\Pages\PageResource;
use App\Filament\Resources\ReusableBlocks\ReusableBlockResource;
use App\Filament\Resources\Templates\TemplateResource;
use App\Http\Controllers\Controller;
use App\Models\Asset;
use App\Models\CourseCategory;
use App\Models\FormDefinition;
use App\Models\Page;
use App\Models\ReusableBlock;
use App\Services\PageRenderer;
use App\Support\VisualBuilder;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

/** GrapesJS visual builder (Oxygen-style) for pages, templates and reusable blocks. */
class BuilderController extends Controller
{
    protected function record(string $type, int $id)
    {
        $class = VisualBuilder::modelClass($type);

        return $class::findOrFail($id);
    }

    public function edit(string $type, int $id)
    {
        $record = $this->record($type, $id);
        $backUrl = match ($type) {
            'page' => PageResource::getUrl('edit', ['record' => $record]),
            'template' => TemplateResource::getUrl('edit', ['record' => $record]),
            'block' => ReusableBlockResource::getUrl('edit', ['record' => $record]),
        };

        return view('builder.editor', [
            'type' => $type,
            'record' => $record,
            'title' => $record->title ?? $record->name,
            'backUrl' => $backUrl,
            'viewUrl' => $type === 'page' ? $record->url : null,
            'project' => $record->builder_json ? json_decode($record->builder_json, true) : null,
            'html' => $record->html ?? '',
            'css' => $record->css ?? '',
            'saveUrl' => route('builder.save', [$type, $record->id]),
            'blocks' => ReusableBlock::orderBy('name')->get(['id', 'name', 'category', 'is_global', 'html', 'css']),
            'forms' => FormDefinition::pluck('name', 'slug'),
            'categories' => CourseCategory::orderBy('sort')->pluck('name', 'slug'),
            'assets' => Asset::with('media')->latest()->limit(200)->get()->map(fn ($a) => ['src' => $a->url, 'name' => $a->title])->filter(fn ($a) => $a['src'])->values(),
            'revisions' => method_exists($record, 'revisions') ? $record->revisions()->latest()->limit(15)->get(['id', 'created_at', 'note']) : collect(),
        ]);
    }

    public function save(Request $request, string $type, int $id)
    {
        $record = $this->record($type, $id);
        $data = $request->validate([
            'html' => 'nullable|string',
            'css' => 'nullable|string',
            'project' => 'nullable|string',
            'publish' => 'nullable|boolean',
        ]);

        $record->forceFill([
            'html' => $this->clean($data['html'] ?? ''),
            'css' => $data['css'] ?? '',
            'builder_json' => $data['project'] ?? null,
        ]);
        if ($record instanceof Page && $request->boolean('publish')) {
            $record->status = 'published';
            $record->published_at ??= now();
        }
        $record->save();
        if (method_exists($record, 'snapshot')) {
            $record->snapshot($request->boolean('publish') ? 'Published from builder' : 'Saved from builder');
        }

        return response()->json(['ok' => true, 'saved_at' => now()->format('H:i'), 'status' => $record->status ?? null]);
    }

    public function restore(string $type, int $id, int $revision)
    {
        $record = $this->record($type, $id);
        $rev = $record->revisions()->findOrFail($revision);
        $record->restoreRevision($rev);

        return redirect()->route('builder.edit', [$type, $id]);
    }

    /** Server-rendered preview of a dynamic block for the canvas. */
    public function dynamic(Request $request, PageRenderer $renderer)
    {
        $attrs = collect($request->query())->mapWithKeys(fn ($v, $k) => [preg_replace('/^data-/', '', $k) => (string) $v])->all();

        return response($renderer->renderDynamic($attrs))->header('Content-Type', 'text/html');
    }

    /** GrapesJS asset-manager upload: stores in the media library. */
    public function upload(Request $request)
    {
        $request->validate(['files' => 'required|array', 'files.*' => 'file|max:20480|mimes:jpg,jpeg,png,gif,webp,svg,pdf,mp4']);
        $out = [];
        foreach ($request->file('files') as $file) {
            $asset = Asset::create(['title' => Str::of($file->getClientOriginalName())->beforeLast('.')->replace(['-', '_'], ' ')->title(), 'uploaded_by' => auth()->id()]);
            $asset->addMedia($file)->toMediaCollection('file', 'public');
            $out[] = ['src' => $asset->fresh()->url, 'name' => $asset->title];
        }

        return response()->json(['data' => $out]);
    }

    /** Strip scripts / inline event handlers that editors could paste in. */
    protected function clean(string $html): string
    {
        $html = preg_replace('~<script\b[^>]*>.*?</script>~is', '', $html);
        $html = preg_replace('~\son[a-z]+\s*=\s*("[^"]*"|\'[^\']*\'|[^\s>]+)~i', '', $html);
        // GrapesJS wraps content in <body>; keep the inner markup only
        if (preg_match('~<body[^>]*>(.*)</body>~is', $html, $m)) {
            $html = $m[1];
        }

        return trim($html);
    }
}
