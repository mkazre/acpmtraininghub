<?php

namespace App\Models\Concerns;

use App\Models\PageRevision;
use Illuminate\Database\Eloquent\Relations\MorphMany;

trait HasRevisions
{
    public function revisions(): MorphMany
    {
        return $this->morphMany(PageRevision::class, 'revisionable')->latest();
    }

    public function snapshot(?string $note = null): PageRevision
    {
        $rev = $this->revisions()->create([
            'title' => $this->title ?? $this->name ?? null,
            'builder_json' => $this->builder_json ?? null,
            'html' => $this->html ?? null,
            'css' => $this->css ?? null,
            'body' => $this->body ?? null,
            'user_id' => auth()->id(),
            'note' => $note,
        ]);

        // keep the 50 most recent revisions
        $this->revisions()->skip(50)->take(PHP_INT_MAX)->get()->each->delete();

        return $rev;
    }

    public function restoreRevision(PageRevision $rev): void
    {
        $this->snapshot('Before restoring revision #'.$rev->id);
        foreach (['builder_json', 'html', 'css', 'body'] as $col) {
            if (array_key_exists($col, $this->getAttributes())) {
                $this->{$col} = $rev->{$col};
            }
        }
        $this->save();
    }
}
