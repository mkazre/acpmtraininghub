@if(setting('cookie_consent', true))
{{-- POPIA-aligned cookie consent --}}
<div x-data="{ show: !localStorage.getItem('acpm_cookies'), details: false, set(v) { localStorage.setItem('acpm_cookies', v); this.show = false; if (window.gtag) gtag('consent', 'update', { analytics_storage: v === 'all' ? 'granted' : 'denied' }); } }"
     x-show="show" x-cloak x-transition.opacity
     class="fixed bottom-0 inset-x-0 sm:bottom-5 sm:left-5 sm:right-auto sm:max-w-[440px] z-[55] bg-white border border-acpm-line border-t-[3px] border-t-acpm-navy shadow-[0_24px_60px_rgba(18,38,63,.22)] p-6"
     role="dialog" aria-label="Cookie preferences">
    <p class="m-0 font-heading font-semibold text-[19px]">Your privacy</p>
    <p class="mt-2 mb-0 text-[14px] text-acpm-muted">We use essential cookies to sign you in and keep your progress. With your permission we also use analytics cookies to improve the Training Hub, in line with POPIA.</p>
    <div x-show="details" x-collapse class="mt-3 text-[13px] text-acpm-muted space-y-1">
        <p class="m-0"><strong class="text-acpm-ink">Essential:</strong> sign-in, security, cart. Always on.</p>
        <p class="m-0"><strong class="text-acpm-ink">Analytics:</strong> anonymous usage statistics.</p>
    </div>
    <div class="mt-4 flex flex-wrap gap-2">
        <button type="button" class="btn btn-primary btn-sm" @click="set('all')">Accept all</button>
        <button type="button" class="btn btn-outline btn-sm" @click="set('essential')">Essential only</button>
        <button type="button" class="text-[14px] font-semibold text-acpm-link px-2" @click="details=!details" x-text="details ? 'Hide details' : 'Details'"></button>
    </div>
</div>
@endif
