<?php

namespace App\Services;

use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\View;

/**
 * Turns page-builder HTML into the final page: replaces <x-dynamic type="..."> placeholders
 * with server-rendered Blade components, and evaluates visibility conditions
 * (data-visibility="auth|guests", data-roles="admin,learner", data-enrolled="course-slug").
 */
class PageRenderer
{
    public const DYNAMIC_TYPES = [
        'course-grid' => 'dynamic.course-grid',
        'category-grid' => 'dynamic.category-grid',
        'upcoming-sessions' => 'dynamic.upcoming-sessions',
        'latest-posts' => 'dynamic.latest-posts',
        'learner-progress' => 'dynamic.learner-progress',
        'cpd-summary' => 'dynamic.cpd-summary',
        'form' => 'dynamic.form',
        'reusable-block' => 'dynamic.reusable-block',
        'announcement' => 'dynamic.announcement',
        'search' => 'dynamic.search',
        'token-packs' => 'dynamic.token-packs',
    ];

    public function render(?string $html): string
    {
        if (! $html) {
            return '';
        }
        $html = $this->applyConditions($html);

        return preg_replace_callback(
            '~<x-dynamic\b([^>]*)>(?:.*?</x-dynamic>)?~is',
            fn ($m) => $this->renderDynamic($this->attributes($m[1])),
            $html
        );
    }

    public function renderDynamic(array $attrs): string
    {
        $type = $attrs['type'] ?? null;
        $view = self::DYNAMIC_TYPES[$type] ?? null;
        if (! $view || ! View::exists($view)) {
            return '<!-- unknown dynamic block: '.e((string) $type).' -->';
        }
        try {
            return view($view, ['attrs' => $attrs])->render();
        } catch (\Throwable $e) {
            report($e);

            return app()->isLocal() ? '<div style="padding:16px;border:1px dashed #c00;color:#c00">Dynamic block error: '.e($e->getMessage()).'</div>' : '';
        }
    }

    /** Remove elements whose data-visibility / data-roles / data-enrolled conditions fail. */
    public function applyConditions(string $html): string
    {
        if (! preg_match('/data-(visibility|roles|enrolled)=/', $html)) {
            return $html;
        }
        $dom = new \DOMDocument;
        libxml_use_internal_errors(true);
        $dom->loadHTML('<?xml encoding="utf-8"?><div id="__root">'.$html.'</div>', LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD);
        libxml_clear_errors();
        $xpath = new \DOMXPath($dom);
        $user = auth()->user();

        foreach (iterator_to_array($xpath->query('//*[@data-visibility or @data-roles or @data-enrolled]')) as $el) {
            $show = true;
            $vis = $el->getAttribute('data-visibility');
            if ($vis === 'auth' && ! $user) {
                $show = false;
            }
            if ($vis === 'guests' && $user) {
                $show = false;
            }
            if ($roles = $el->getAttribute('data-roles')) {
                $show = $show && $user && $user->hasAnyRole(array_map('trim', explode(',', $roles)));
            }
            if ($enrolled = $el->getAttribute('data-enrolled')) {
                $negate = str_starts_with($enrolled, '!');
                $slug = ltrim($enrolled, '!');
                $is = $user && $user->enrolments()->whereHas('course', fn ($q) => $q->where('slug', $slug))->exists();
                $show = $show && ($negate ? ! $is : $is);
            }
            if (! $show) {
                $el->parentNode->removeChild($el);
            }
        }
        $root = $dom->getElementById('__root');
        $out = '';
        foreach ($root->childNodes as $child) {
            $out .= $dom->saveHTML($child);
        }

        return $out;
    }

    protected function attributes(string $raw): array
    {
        preg_match_all('~([\w:-]+)\s*=\s*"([^"]*)"~', $raw, $m, PREG_SET_ORDER);
        $out = [];
        foreach ($m as $a) {
            $key = preg_replace('/^data-/', '', $a[1]);
            $out[$key] = html_entity_decode($a[2]);
        }

        return $out;
    }
}
