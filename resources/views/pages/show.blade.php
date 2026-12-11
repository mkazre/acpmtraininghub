<x-layout.app :seo="$page" :active="$active" :noindex="$page->noindex || $preview" :custom-css="trim($page->css.PHP_EOL.$page->custom_css)">
    @if($preview)
        <div class="bg-acpm-gold text-acpm-ink text-sm text-center py-2 font-semibold">Preview – this page is {{ $page->status }}{{ $page->published_at?->isFuture() ? ' (scheduled for '.$page->published_at->format('j M Y H:i').')' : '' }}</div>
    @endif

    @if($page->layout === 'rich')
        <section class="bg-acpm-surface border-b border-acpm-line">
            <div class="container-site pt-14 pb-12 flex flex-col gap-4">
                <x-breadcrumb :items="array_filter([$page->parent ? [$page->parent->title, $page->parent->url] : null, [$page->title, null]])" />
                <h1 class="h-page">{{ $page->title }}</h1>
            </div>
        </section>
        <section class="container-site py-14">
            <div class="prose-acpm">{!! $page->body !!}</div>
        </section>
    @else
        <div class="b-root builder-content">{!! $html !!}</div>
    @endif
</x-layout.app>
