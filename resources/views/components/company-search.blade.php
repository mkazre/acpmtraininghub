@props(['help' => null, 'required' => false])
@php $chosen = old('company_id') ? \App\Models\Company::where('is_listed', true)->find(old('company_id'), ['id', 'name']) : null; @endphp
<div class="sm:col-span-2 relative" x-data="{
        q: @js($chosen?->name ?? ''), id: @js($chosen?->id), found: [], searched: false,
        async look() {
            this.id = null; this.searched = false;
            if (this.q.trim().length < 3) { this.found = []; return; }
            const q = this.q;
            const r = await fetch(@js(route('companies.search')) + '?q=' + encodeURIComponent(q), { headers: { Accept: 'application/json' } });
            if (r.ok && q === this.q) { this.found = await r.json(); this.searched = true; }
        },
        pick(c) { this.id = c.id; this.q = c.name; this.found = []; this.searched = false; },
    }" @click.outside="found = []">
    <label for="company_search" class="field-label">Your company @unless($required)<span class="font-normal text-acpm-muted">(optional)</span>@endunless</label>
    <input id="company_search" type="text" name="company_name" x-model="q" @input.debounce.350ms="look()" autocomplete="off" class="field" placeholder="Start typing the name" aria-describedby="company_help">
    <input type="hidden" name="company_id" :value="id">
    <div x-show="found.length" x-cloak class="absolute left-0 right-0 z-20 bg-white border border-acpm-navy shadow-[0_16px_40px_rgba(18,38,63,.16)]">
        <template x-for="c in found" :key="c.id">
            <button type="button" @click="pick(c)" class="block w-full text-left px-4 py-3 font-semibold text-acpm-ink border-b border-acpm-line last:border-b-0 hover:bg-acpm-surface" x-text="c.name"></button>
        </template>
    </div>
    <p x-show="id" x-cloak class="m-0 mt-1.5 text-[13px] font-semibold text-acpm-success">✓ Linked once the company approves you</p>
    <p x-show="!id && searched && !found.length" x-cloak class="m-0 mt-1.5 text-[13px] text-acpm-muted">No corporate account with that name. You can carry on without one.</p>
    @if($help)<p id="company_help" x-show="!id" class="field-help">{{ $help }}</p>@endif
    @error('company_id')<p class="field-error">{{ $message }}</p>@enderror
</div>
