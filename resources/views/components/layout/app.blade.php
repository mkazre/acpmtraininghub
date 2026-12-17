@props([
    'title' => null,
    'description' => null,
    'image' => null,
    'canonical' => null,
    'active' => null,
    'noindex' => false,
    'protected' => false,
    'bodyClass' => 'bg-white',
    'seo' => null,
    'focus' => false,
    'customCss' => null,
])
@php
    $siteName = setting('site_name', 'ACPM Training Hub');
    $metaTitle = $seo?->seoTitle() ?? ($title ? $title.' – '.$siteName : $siteName.' – CPD for built-environment professionals');
    $metaDesc = $seo?->seoDescription() ?? $description ?? setting('site_description', 'Competency-aligned, cross-council CPD for construction project managers and built-environment professionals, with verifiable PrivySeal certificates.');
    $metaImage = $seo?->seoImage() ?? $image ?? asset('images/og-default.png');
    $protect = $protected && setting('copy_protection', true);
    $user = auth()->user();
@endphp
<!DOCTYPE html>
<html lang="en-ZA">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>{{ $metaTitle }}</title>
    <meta name="description" content="{{ $metaDesc }}">
    <link rel="canonical" href="{{ $canonical ?? url()->current() }}">
    @if($noindex || setting('discourage_search', false))<meta name="robots" content="noindex,nofollow">@endif
    <meta property="og:site_name" content="{{ $siteName }}">
    <meta property="og:title" content="{{ $metaTitle }}">
    <meta property="og:description" content="{{ $metaDesc }}">
    <meta property="og:url" content="{{ url()->current() }}">
    <meta property="og:type" content="website">
    <meta property="og:image" content="{{ $metaImage }}">
    <meta name="twitter:card" content="summary_large_image">
    <meta name="theme-color" content="#012D6B">
    <link rel="manifest" href="{{ route('pwa.manifest') }}">
    <link rel="icon" type="image/png" href="{{ asset('images/favicon.png') }}">
    <link rel="apple-touch-icon" href="{{ asset('images/icon-192.png') }}">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Open+Sans:wght@400;500;600;700&family=Source+Sans+3:wght@500;600;700&display=swap" rel="stylesheet">
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    @livewireStyles
    @if($css = setting('global_css'))<style>{!! $css !!}</style>@endif
    @if($customCss)<style>{!! $customCss !!}</style>@endif
    {{ $head ?? '' }}
    @if($ga = setting('google_analytics_id'))
        <script async src="https://www.googletagmanager.com/gtag/js?id={{ $ga }}"></script>
        <script>window.dataLayer=window.dataLayer||[];function gtag(){dataLayer.push(arguments)}gtag('consent','default',{analytics_storage:localStorage.getItem('acpm_cookies')==='all'?'granted':'denied'});gtag('js',new Date());gtag('config','{{ $ga }}');</script>
    @endif
</head>
<body class="{{ $bodyClass }} min-h-screen flex flex-col {{ $protect ? 'acpm-protected' : '' }}"
      x-data="a11y()" :class="{ 'a11y-large': large, 'a11y-contrast': contrast }">
    <a href="#main" class="sr-only focus:not-sr-only focus:fixed focus:top-2 focus:left-2 focus:z-[100] focus:bg-white focus:px-4 focus:py-2 focus:text-acpm-navy">Skip to content</a>

    @if(setting('announcement_enabled', true) && ($ann = setting('announcement_text')) && ! $focus)
        <div class="bg-acpm-ink text-white text-[14px]" x-data="{ show: localStorage.getItem('acpm_ann') !== @js(md5($ann)) }" x-show="show" x-cloak>
            <div class="container-site flex items-center justify-center gap-4 py-2.5 text-center relative">
                <span>{{ $ann }}</span>
                @if($annUrl = setting('announcement_url'))
                    <a href="{{ $annUrl }}" class="font-semibold text-acpm-gold-light underline underline-offset-2 hover:text-white">{{ setting('announcement_link_label', 'Renew now') }}</a>
                @endif
                <button type="button" @click="show=false; localStorage.setItem('acpm_ann', @js(md5($ann)))" class="absolute right-4 text-white/70 hover:text-white" aria-label="Dismiss announcement">✕</button>
            </div>
        </div>
    @endif

    <x-layout.header :active="$active" />

    @if(session('impersonator_id'))
        <div class="bg-acpm-gold text-acpm-ink text-sm">
            <div class="container-site py-2 flex justify-between items-center gap-4">
                <span>You are viewing the site as <strong>{{ $user?->name }}</strong>.</span>
                <form method="POST" action="{{ route('impersonate.stop') }}">@csrf<button class="font-semibold underline">Return to admin</button></form>
            </div>
        </div>
    @endif

    <x-flash />

    <main id="main" class="flex-1">
        {{ $slot }}
    </main>

    @unless($focus)
        <x-layout.footer />
    @endunless

    <x-command-palette />
    <x-cookie-consent />
    <x-a11y-toolbar />

    @if($protect && $user)
        <x-copy-protection :user="$user" />
    @endif

    <x-session-keeper />
    @livewireScripts
    @stack('scripts')
    <script>
        function a11y() {
            return {
                large: localStorage.getItem('acpm_a11y_large') === '1',
                contrast: localStorage.getItem('acpm_a11y_contrast') === '1',
                toggle(k) { this[k] = !this[k]; localStorage.setItem('acpm_a11y_' + k, this[k] ? '1' : '0'); }
            }
        }
        if ('serviceWorker' in navigator) { window.addEventListener('load', () => navigator.serviceWorker.register('/sw.js').catch(() => {})); }
    </script>
</body>
</html>
