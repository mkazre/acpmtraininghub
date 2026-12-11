{{-- Ctrl/⌘ + K global search across programmes, pages, posts and (for learners) their own lessons --}}
<div x-data="palette()" x-cloak
     @keydown.window.prevent.ctrl.k="openIt()" @keydown.window.prevent.meta.k="openIt()" @open-palette.window="openIt()"
     @keydown.escape.window="open=false">
    <div x-show="open" class="fixed inset-0 z-[70] flex items-start justify-center pt-[10vh] px-4" role="dialog" aria-modal="true" aria-label="Search">
        <div class="absolute inset-0 bg-acpm-ink/55 backdrop-blur-[2px]" @click="open=false"></div>
        <div class="relative w-full max-w-[640px] bg-white shadow-[0_30px_80px_rgba(0,0,0,.35)] border-t-[3px] border-acpm-gold" x-trap.noscroll="open">
            <label class="flex items-center gap-3 px-5 border-b border-acpm-line">
                <svg aria-hidden="true" width="20" height="20" viewBox="0 0 20 20" fill="none" stroke="#4A5A6E" stroke-width="2"><circle cx="9" cy="9" r="6"/><path d="m14 14 4 4"/></svg>
                <span class="sr-only">Search the Training Hub</span>
                <input x-ref="q" x-model="q" @input.debounce.200ms="search()" @keydown.arrow-down.prevent="move(1)" @keydown.arrow-up.prevent="move(-1)" @keydown.enter.prevent="go()"
                       type="search" placeholder="Search programmes, lessons, insights…" class="flex-1 h-[60px] border-0 outline-none text-[17px] bg-transparent">
                <kbd class="hidden sm:inline text-[11px] text-acpm-muted border border-acpm-line px-1.5 py-0.5">ESC</kbd>
            </label>
            <div class="max-h-[56vh] overflow-y-auto">
                <template x-if="!q && !results.length">
                    <div class="p-5 text-[14px] text-acpm-muted">
                        <p class="eyebrow mb-3">Quick links</p>
                        <div class="grid sm:grid-cols-2 gap-1">
                            <a href="{{ route('catalogue') }}" class="px-3 py-2.5 hover:bg-acpm-surface text-acpm-ink no-underline">All programmes</a>
                            @auth<a href="{{ route('my-learning') }}" class="px-3 py-2.5 hover:bg-acpm-surface text-acpm-ink no-underline">My learning</a>@endauth
                            <a href="{{ route('insights.index') }}" class="px-3 py-2.5 hover:bg-acpm-surface text-acpm-ink no-underline">Research &amp; insights</a>
                            <a href="{{ route('certificates.lookup') }}" class="px-3 py-2.5 hover:bg-acpm-surface text-acpm-ink no-underline">Verify a certificate</a>
                        </div>
                    </div>
                </template>
                <template x-if="q && !loading && !results.length">
                    <p class="p-6 text-acpm-muted">No results for “<span x-text="q"></span>”.</p>
                </template>
                <ul>
                    <template x-for="(r, i) in results" :key="r.url">
                        <li>
                            <a :href="r.url" @mouseenter="idx=i" :class="idx===i ? 'bg-[#EEF3FA]' : ''" class="flex items-center justify-between gap-4 px-5 py-3.5 border-b border-acpm-line text-acpm-ink no-underline">
                                <span class="min-w-0">
                                    <span class="block font-semibold truncate" x-text="r.title"></span>
                                    <span class="block text-[13px] text-acpm-muted truncate" x-text="r.meta"></span>
                                </span>
                                <span class="chip chip-muted shrink-0" x-text="r.type"></span>
                            </a>
                        </li>
                    </template>
                </ul>
            </div>
            <div class="px-5 py-2.5 bg-acpm-surface text-[12px] text-acpm-muted flex gap-4"><span>↑↓ navigate</span><span>↵ open</span><span class="ml-auto">Ctrl + K</span></div>
        </div>
    </div>
</div>
<script>
    function palette() {
        return {
            open: false, q: '', results: [], idx: 0, loading: false,
            openIt() { this.open = true; this.$nextTick(() => this.$refs.q.focus()); },
            async search() {
                if (this.q.trim().length < 2) { this.results = []; return; }
                this.loading = true;
                const r = await fetch('{{ route('search.json') }}?q=' + encodeURIComponent(this.q), { headers: { Accept: 'application/json' } });
                this.results = (await r.json()).results || [];
                this.idx = 0; this.loading = false;
            },
            move(d) { this.idx = Math.max(0, Math.min(this.results.length - 1, this.idx + d)); },
            go() { if (this.results[this.idx]) location.href = this.results[this.idx].url; else if (this.q) location.href = '{{ route('search') }}?q=' + encodeURIComponent(this.q); }
        }
    }
</script>
