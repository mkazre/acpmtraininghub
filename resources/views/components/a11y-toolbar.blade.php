@if(setting('a11y_toolbar', true))
<div class="fixed right-0 bottom-24 z-[50] no-print" x-data="{ open: false }">
    <button type="button" @click="open=!open" class="w-11 h-11 bg-acpm-navy text-white flex items-center justify-center shadow-lg hover:bg-acpm-navy-dark" aria-label="Accessibility options" :aria-expanded="open.toString()">
        <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><circle cx="12" cy="4.5" r="1.8"/><path d="M5 8.5l7 1.5 7-1.5M12 10v5m0 0-3 6m3-6 3 6"/></svg>
    </button>
    <div x-show="open" x-cloak x-transition @click.outside="open=false" class="absolute right-12 bottom-0 w-[240px] bg-white border border-acpm-line shadow-[0_18px_40px_rgba(18,38,63,.16)] p-4 text-[14px]">
        <p class="eyebrow mb-3">Accessibility</p>
        <label class="flex items-center justify-between gap-3 py-2 cursor-pointer"><span>Larger text</span><input type="checkbox" class="check" :checked="large" @change="toggle('large')"></label>
        <label class="flex items-center justify-between gap-3 py-2 cursor-pointer"><span>High contrast</span><input type="checkbox" class="check" :checked="contrast" @change="toggle('contrast')"></label>
    </div>
</div>
@endif
