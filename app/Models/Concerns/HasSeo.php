<?php

namespace App\Models\Concerns;

use App\Support\Media;
use Illuminate\Support\Str;

trait HasSeo
{
    public function seoTitle(): string
    {
        return $this->seo_title ?: ($this->title ?? $this->name).' – '.setting('site_name', 'ACPM Training Hub');
    }

    public function seoDescription(): ?string
    {
        if ($this->seo_description) {
            return $this->seo_description;
        }
        $src = $this->summary ?? $this->excerpt ?? $this->description ?? $this->body ?? $this->html ?? '';

        return Str::limit(trim(preg_replace('/\s+/', ' ', strip_tags((string) $src))), 158) ?: null;
    }

    public function seoImage(): ?string
    {
        $img = $this->og_image ?? $this->featured_image ?? null;

        return $img ? Media::url($img) : null;
    }
}
