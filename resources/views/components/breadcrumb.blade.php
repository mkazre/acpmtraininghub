@props(['items' => [], 'dark' => false])
@php $c = $dark ? 'text-acpm-on-navy-muted' : 'text-acpm-muted'; @endphp
<nav aria-label="Breadcrumb" class="text-[14px] {{ $c }}">
    <ol class="flex flex-wrap items-center gap-x-1.5">
        <li><a href="{{ route('home') }}" class="{{ $c }} no-underline hover:underline">Home</a></li>
        @foreach($items as [$label, $url])
            <li aria-hidden="true">/</li>
            <li>
                @if($url && ! $loop->last)
                    <a href="{{ $url }}" class="{{ $c }} no-underline hover:underline">{{ $label }}</a>
                @else
                    <span @if($loop->last) aria-current="page" @endif>{{ $label }}</span>
                @endif
            </li>
        @endforeach
    </ol>
</nav>
<script type="application/ld+json">{!! json_encode(['@context' => 'https://schema.org', '@type' => 'BreadcrumbList', 'itemListElement' => collect([['Home', route('home')]])->merge($items)->values()->map(fn ($i, $k) => ['@type' => 'ListItem', 'position' => $k + 1, 'name' => $i[0], 'item' => $i[1] ?? url()->current()])->all()], JSON_UNESCAPED_SLASHES) !!}</script>
