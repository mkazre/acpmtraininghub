@php
    $q = \App\Models\Post::published()->latest('published_at');
    if (! empty($attrs['category'])) $q->whereHas('categories', fn ($c) => $c->where('slug', $attrs['category']));
    $posts = $q->limit((int) ($attrs['limit'] ?? 3))->get();
@endphp
<div class="grid gap-6" style="grid-template-columns: repeat(auto-fill, minmax(280px, 1fr))">
    @forelse($posts as $post)
        <x-post-card :post="$post" />
    @empty
        <p class="text-acpm-muted">Insights will appear here soon.</p>
    @endforelse
</div>
