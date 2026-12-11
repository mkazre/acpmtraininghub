@php $block = \App\Models\ReusableBlock::find($attrs['id'] ?? 0); @endphp
@if($block)
    @if($block->css)<style>{!! $block->css !!}</style>@endif
    {!! app(\App\Services\PageRenderer::class)->render($block->html) !!}
@endif
