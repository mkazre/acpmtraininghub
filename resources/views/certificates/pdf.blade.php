@php
    // A4 in points: landscape 842x595, portrait 595x842. Field x/y/width are percentages.
    $W = $landscape ? 842 : 595; $H = $landscape ? 595 : 842;
@endphp
<!DOCTYPE html>
<html><head><meta charset="utf-8"><style>
    @page { margin: 0; }
    html, body { margin: 0; padding: 0; }
    body { font-family: DejaVu Sans, sans-serif; }
    .page { position: relative; width: {{ $W }}pt; height: {{ $H }}pt; overflow: hidden; }
    .bg { position: absolute; left: 0; top: 0; width: {{ $W }}pt; height: {{ $H }}pt; }
    .frame { position: absolute; left: 22pt; top: 22pt; right: 22pt; bottom: 22pt; border: 2pt solid #012D6B; }
    .frame2 { position: absolute; left: 30pt; top: 30pt; right: 30pt; bottom: 30pt; border: 0.75pt solid #A29061; }
    .band { position: absolute; left: 0; top: 0; width: 14pt; height: {{ $H }}pt; background: #012D6B; }
    .band2 { position: absolute; left: 14pt; top: 0; width: 5pt; height: {{ $H }}pt; background: #A29061; }
    .f { position: absolute; line-height: 1.2; }
</style></head><body>
<div class="page">
    @if($background)
        <img class="bg" src="{{ $background }}">
    @else
        <div class="band"></div><div class="band2"></div>
        <div class="frame"></div><div class="frame2"></div>
        @if($logo)<img src="{{ $logo }}" style="position:absolute; left:{{ $W / 2 - 80 }}pt; top:44pt; height:58pt;">@endif
    @endif

    @foreach($fields as $f)
        @php
            $w = ($f['width'] ?? 60) / 100 * $W;
            $x = ($f['x'] ?? 50) / 100 * $W;
            $left = match ($f['align'] ?? 'center') { 'left' => $x, 'right' => $x - $w, default => $x - $w / 2 };
            $top = ($f['y'] ?? 50) / 100 * $H;
        @endphp
        @if(($f['key'] ?? '') === 'qr')
            @php $size = ($f['size'] ?? 20) / 100 * min($W, $H) * 0.5; @endphp
            <img class="f" src="{{ $qr }}" style="left: {{ $x - $size / 2 }}pt; top: {{ $top - $size / 2 }}pt; width: {{ $size }}pt; height: {{ $size }}pt;">
        @else
            @php $text = ($f['key'] ?? '') === 'static_text' ? ($f['text'] ?? '') : ($values[$f['key']] ?? ''); @endphp
            <div class="f" style="left: {{ $left }}pt; top: {{ $top }}pt; width: {{ $w }}pt; text-align: {{ $f['align'] ?? 'center' }}; font-size: {{ $f['font_size'] ?? 14 }}pt; font-weight: {{ ($f['font_weight'] ?? '400') >= 600 ? 'bold' : 'normal' }}; color: {{ $f['color'] ?? '#12263F' }}; letter-spacing: {{ ($f['key'] ?? '') === 'static_text' && ($f['font_size'] ?? 14) <= 16 ? '1.5pt' : '0' }};@if(in_array($f['key'] ?? '', ['topics', 'cpd_details'])) white-space: pre-line; line-height: 1.45;@endif">{{ $text }}</div>
        @endif
    @endforeach
</div>
</body></html>
