@php $logo = public_path('images/acpm-training-hub-logo.png'); $logo = file_exists($logo) ? 'data:image/png;base64,'.base64_encode(file_get_contents($logo)) : null; @endphp
<!doctype html>
<html>
<head>
<meta charset="utf-8">
<style>
    @page { margin: 24mm 22mm 22mm; }
    body { font-family: DejaVu Sans, sans-serif; font-size: 11px; color: #1A2433; line-height: 1.6; }
    .rule { border-bottom: 2px solid #012D6B; margin: 10px 0 22px; }
    .muted { color: #6B7787; }
    footer { position: fixed; bottom: -12mm; left: 0; right: 0; font-size: 8px; color: #6B7787; text-align: center; }
</style>
</head>
<body>
<footer>{{ $course->title }} · contribution letter for {{ $presenter->name }} · {{ now()->format('j F Y') }}</footer>
@if($logo)<img src="{{ $logo }}" style="height:46px">@endif
<div class="rule"></div>
<p class="muted" style="margin:0 0 18px">{{ now()->format('j F Y') }}</p>
<div style="white-space: pre-line">{{ $body }}</div>
</body>
</html>
