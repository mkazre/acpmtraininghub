@props(['user'])
@php
    $mark = trim($user->name.' · '.$user->email.($user->member_no ? ' · '.$user->member_no : ''));
    $opts = [
        'watermark' => (bool) setting('protect_watermark', true),
        'noCopy' => (bool) setting('protect_no_copy', true),
        'noPrint' => (bool) setting('protect_no_print', true),
        'devtools' => (bool) setting('protect_devtools', true),
        'logUrl' => route('protection.log'),
    ];
@endphp
{{--
    Copy-protection layer for course content (lessons, topics, quizzes, materials).
    Deterrence + traceability: no select/copy/cut/right-click/drag/print, keyboard shortcut blocking,
    dynamic moving watermark with the learner's identity over content and video, DevTools detection.
    Server side: signed expiring material URLs, stamped PDFs, single active session.
--}}
<style>
    .acpm-protected [data-protect] { -webkit-user-select: none; user-select: none; -webkit-touch-callout: none; }
    .acpm-protected [data-protect] img, .acpm-protected [data-protect] video { -webkit-user-drag: none; user-drag: none; pointer-events: auto; }
    .acpm-wm { position: absolute; inset: 0; pointer-events: none; z-index: 5; overflow: hidden; }
    .acpm-wm span { position: absolute; white-space: nowrap; font: 600 13px/1 'Open Sans', sans-serif; color: rgba(18, 38, 63, .085); transform: rotate(-24deg); user-select: none; }
    .acpm-wm.on-dark span { color: rgba(255, 255, 255, .16); }
    .acpm-wm-float { position: absolute; z-index: 6; pointer-events: none; font: 600 12px/1.2 'Open Sans', sans-serif; color: rgba(255, 255, 255, .55); text-shadow: 0 1px 2px rgba(0,0,0,.4); transition: top 1.2s ease, left 1.2s ease; }
    @media print { .acpm-protected main { display: none !important; } .acpm-protected::after { content: 'Printing course content is disabled. Download your certificate or CPD record from My learning.'; display: block; padding: 40px; font: 16px 'Open Sans', sans-serif; } }
</style>
<div id="acpm-devtools-shield" x-data x-cloak class="hidden fixed inset-0 z-[90] bg-acpm-navy text-white items-center justify-center p-8 text-center">
    <div class="max-w-md">
        <p class="font-heading text-[26px] font-semibold m-0">Content protected</p>
        <p class="mt-3 text-acpm-on-navy">Developer tools are not permitted while viewing course content. Close them to continue learning.</p>
    </div>
</div>
<script>
(function () {
    const o = @json($opts), mark = @json($mark . ' · ' . now()->format('Y-m-d H:i'));
    const log = (event, subject) => navigator.sendBeacon && navigator.sendBeacon(o.logUrl, new Blob([JSON.stringify({ event, subject, _token: document.querySelector('meta[name=csrf-token]').content })], { type: 'application/json' }));
    const inProtected = (el) => el && el.closest && el.closest('[data-protect]');

    if (o.noCopy) {
        ['copy', 'cut', 'dragstart', 'selectstart'].forEach(ev => document.addEventListener(ev, e => {
            if (inProtected(e.target) && !e.target.closest('input,textarea,[contenteditable]')) { e.preventDefault(); if (ev === 'copy') { log('copy_attempt', location.pathname); window.dispatchEvent(new CustomEvent('toast', { detail: { type: 'warn', text: 'Copying course content is disabled.' } })); } }
        }));
        document.addEventListener('contextmenu', e => { if (inProtected(e.target)) e.preventDefault(); });
        document.addEventListener('keydown', e => {
            const k = e.key.toLowerCase(), mod = e.ctrlKey || e.metaKey;
            if ((mod && ['c', 'x', 's', 'u', 'a'].includes(k) && !e.target.closest('input,textarea,[contenteditable]')) || (mod && k === 'p' && o.noPrint)
                || k === 'f12' || (mod && e.shiftKey && ['i', 'j', 'c'].includes(k))) {
                e.preventDefault();
            }
        });
    }

    if (o.watermark) {
        const paint = () => document.querySelectorAll('[data-watermark]').forEach(host => {
            if (host.querySelector(':scope > .acpm-wm')) return;
            if (getComputedStyle(host).position === 'static') host.style.position = 'relative';
            const wm = document.createElement('div');
            wm.className = 'acpm-wm' + (host.dataset.watermark === 'dark' ? ' on-dark' : '');
            const rows = Math.ceil(host.offsetHeight / 120) + 1, cols = Math.ceil(host.offsetWidth / 320) + 1;
            for (let r = 0; r < rows; r++) for (let c = 0; c < cols; c++) {
                const s = document.createElement('span'); s.textContent = mark;
                s.style.top = (r * 120 + 30) + 'px'; s.style.left = (c * 320 - (r % 2) * 160) + 'px'; wm.appendChild(s);
            }
            host.appendChild(wm);
            if (host.dataset.watermark === 'dark') {
                const f = document.createElement('div'); f.className = 'acpm-wm-float'; f.textContent = mark; host.appendChild(f);
                const move = () => { f.style.top = (8 + Math.random() * 78) + '%'; f.style.left = (4 + Math.random() * 60) + '%'; };
                move(); setInterval(move, 7000);
            }
        });
        paint(); window.addEventListener('resize', () => { document.querySelectorAll('.acpm-wm').forEach(n => n.remove()); paint(); });
        new MutationObserver(paint).observe(document.body, { childList: true, subtree: true });
    }

    if (o.devtools) {
        const shield = document.getElementById('acpm-devtools-shield');
        let flagged = false;
        setInterval(() => {
            const open = (window.outerWidth - window.innerWidth > 170) || (window.outerHeight - window.innerHeight > 200);
            shield.classList.toggle('hidden', !open); shield.classList.toggle('flex', open);
            if (open && !flagged) { flagged = true; log('devtools', location.pathname); }
        }, 1200);
    }
})();
</script>
