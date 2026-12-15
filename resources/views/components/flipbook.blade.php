@props(['name', 'url', 'open' => false])
{{-- One "view online only" material. Behaviour: resources/js/flipbook.js --}}
@once
    @vite('resources/js/flipbook.js')
    <style>
        .fb-panel { display: flex; flex-direction: column; border: 1px solid #D5DBE4; border-top: 0; background: #E9EDF3; }
        .fb-panel[hidden], .fb-panel [hidden] { display: none; }
        .fb-stage { display: flex; overflow: auto; padding: 12px; min-height: 260px; }
        .fb-panel.is-full { position: fixed; inset: 0; z-index: 80; width: 100%; height: 100vh; height: 100dvh; border: 0; padding: env(safe-area-inset-top) env(safe-area-inset-right) env(safe-area-inset-bottom) env(safe-area-inset-left); }
        .fb-panel.is-full .fb-stage { flex: 1; min-height: 0; }
        .fb-tools { display: flex; flex-wrap: wrap; align-items: center; justify-content: center; gap: 8px; padding: 10px 12px; background: #fff; border-bottom: 1px solid #D5DBE4; font-size: 14px; }
        .fb-tools button { min-width: 40px; height: 40px; padding: 0 12px; border: 1px solid #C3CBD7; background: #fff; color: #12263F; font-weight: 600; }
        .fb-tools button:hover:not(:disabled) { border-color: #012D6B; color: #012D6B; }
        .fb-tools button:disabled { opacity: .4; cursor: not-allowed; }
        .fb-tools input { width: 58px; height: 40px; border: 1px solid #C3CBD7; text-align: center; }
        /* flipbook.js sets the exact size; the library's own ratio padding is wrong after a rotation */
        .fb-stage .stf__wrapper { height: 100%; padding-bottom: 0 !important; }
        .fb-page { background: #fff; overflow: hidden; }
        .fb-page canvas { display: block; width: 100%; height: 100%; object-fit: contain; }
        .fb-page:not(.is-ready) { background: #fff linear-gradient(#E3E7ED, #E3E7ED) center / 40% 2px no-repeat; }
        .fb-rotate { display: none; margin: 0; padding: 8px 12px; background: #012D6B; color: #fff; font-size: 13px; text-align: center; }
        @media (max-width: 640px) and (orientation: portrait) { .fb-rotate:not([hidden]) { display: block; } }
        @media (max-width: 640px) {
            .fb-stage { padding: 6px; min-height: 180px; }
            .fb-tools { gap: 6px; padding: 8px; }
            .fb-tools button { min-width: 44px; height: 44px; padding: 0 10px; }
            .fb-tools input { width: 50px; height: 44px; font-size: 16px; }
        }
        /* Phone held sideways: give the height to the page */
        @media (max-height: 480px) {
            .fb-panel.is-full .fb-stage { padding: 4px; min-height: 0; }
            .fb-panel.is-full .fb-tools { flex-wrap: nowrap; gap: 6px; padding: 3px 8px; font-size: 13px; }
            .fb-panel.is-full .fb-tools button, .fb-panel.is-full .fb-tools input { height: 36px; }
        }
    </style>
@endonce
<div data-flipbook data-protect data-url="{{ $url }}" @if($open) data-open @endif>
    <button type="button" data-fb="toggle" aria-expanded="false" class="w-full flex justify-between items-center gap-4 px-5 py-4 border border-acpm-line bg-white text-acpm-ink text-left hover:border-acpm-ink">
        <span class="flex items-center gap-3 min-w-0">
            <svg width="20" height="20" viewBox="0 0 20 20" fill="none" stroke="#4A5A6E" stroke-width="1.8" class="shrink-0" aria-hidden="true"><path d="M10 5.5C8 4 5 3.5 2 4v11.5c3-.5 6 0 8 1.5 2-1.5 5-2 8-1.5V4c-3-.5-6 0-8 1.5zM10 5.5V17"/></svg>
            <span class="font-semibold">{{ $name }}</span>
        </span>
        <span data-fb="toggle-label" class="text-acpm-link text-[14px] font-semibold shrink-0">View online</span>
    </button>
    <div data-fb="panel" class="fb-panel" hidden>
        <p data-fb="message" class="m-0 px-5 py-6 text-[15px] text-acpm-ink" role="status" hidden></p>
        <div data-fb="tools" class="fb-tools">
            <button type="button" data-fb="prev" aria-label="Previous page">←</button>
            <label class="flex items-center gap-2"><span>Page</span> <input type="number" min="1" value="1" data-fb="number" aria-label="Page number"> <span data-fb="count" class="whitespace-nowrap"></span></label>
            <button type="button" data-fb="next" aria-label="Next page">→</button>
            <button type="button" data-fb="out" aria-label="Zoom out">−</button>
            <button type="button" data-fb="in" aria-label="Zoom in">+</button>
            <button type="button" data-fb="full" aria-pressed="false"><span data-fb="full-label">Full screen</span></button>
        </div>
        <p data-fb="rotate" class="fb-rotate" hidden>Turn your phone sideways for a larger view.</p>
        <div data-fb="stage" class="fb-stage"></div>
    </div>
</div>
