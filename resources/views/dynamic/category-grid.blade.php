@php
    $cats = \App\Models\CourseCategory::orderBy('sort')->orderBy('name')->limit((int) ($attrs['limit'] ?? 12))->get();
@endphp
<div class="b-cat-grid">
    @foreach($cats as $cat)
        <a href="{{ route('catalogue.category', $cat) }}" class="b-cat-card">
            <span class="b-cat-num">{{ str_pad($loop->iteration, 2, '0', STR_PAD_LEFT) }}</span>
            <span class="b-cat-label">{{ $cat->name }}<i aria-hidden="true">→</i></span>
        </a>
    @endforeach
</div>
