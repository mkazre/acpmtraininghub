@php
    $q = \App\Models\Course::published()->with('category')->withAvg(['reviews' => fn ($r) => $r->where('is_approved', true)], 'rating');
    if (! empty($attrs['category'])) {
        $q->whereHas('category', fn ($c) => $c->whereIn('slug', array_map('trim', explode(',', $attrs['category']))));
    }
    if (! empty($attrs['format'])) $q->where('format', $attrs['format']);
    if (($attrs['price'] ?? null) === 'free') $q->where(fn ($w) => $w->whereIn('access_mode', ['open', 'free'])->orWhere('price_cents', 0));
    if (($attrs['price'] ?? null) === 'paid') $q->whereNotIn('access_mode', ['open', 'free'])->where('price_cents', '>', 0);
    match ($attrs['sort'] ?? 'order') {
        'order' => $q->orderBy('sort')->orderByDesc('published_at'),
        'featured' => $q->orderByDesc('is_featured')->orderBy('sort')->orderByDesc('published_at'),
        'cpd' => $q->orderByDesc('cpd_credits'),
        'price' => $q->orderBy('price_cents'),
        'title' => $q->orderBy('title'),
        default => $q->orderByDesc('published_at')->orderByDesc('id'),
    };
    $courses = $q->limit((int) ($attrs['limit'] ?? 6))->get();
@endphp
@if($courses->isEmpty())
    <p class="text-acpm-muted">New programmes are being added. Check back soon.</p>
@else
    <div class="grid gap-6" style="grid-template-columns: repeat(auto-fill, minmax({{ (int) ($attrs['min'] ?? 260) }}px, 1fr))">
        @foreach($courses as $course)
            <x-course-card :course="$course" :index="$loop->index" />
        @endforeach
    </div>
@endif
