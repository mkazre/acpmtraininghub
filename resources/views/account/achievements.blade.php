<x-layout.account title="Achievements">
    <div class="card p-7 flex flex-wrap items-center gap-6">
        <span class="w-16 h-16 rounded-full bg-acpm-gold text-acpm-ink flex items-center justify-center text-[28px]" aria-hidden="true">🔥</span>
        <div><p class="eyebrow">Current streak</p><p class="m-0 font-heading text-[34px] font-semibold leading-tight">{{ $streak }} {{ $streak === 1 ? 'day' : 'days' }}</p><p class="m-0 text-acpm-muted text-[15px]">Complete at least one lesson a day to keep your streak going.</p></div>
        <div class="ml-auto text-right"><p class="m-0 text-acpm-muted text-[14px]">Badges earned</p><p class="m-0 font-heading text-[34px] font-semibold">{{ $owned->count() }} / {{ $all->count() }}</p></div>
    </div>
    <div class="card p-8 grid gap-8" style="grid-template-columns: repeat(auto-fill, minmax(130px, 1fr))">
        @forelse($all as $b)
            <div class="flex flex-col items-center gap-2">
                <x-badge-icon :badge="$b" :earned="$owned->has($b->id)" size="lg" />
                <p class="m-0 text-[12px] text-acpm-muted text-center">{{ $owned->has($b->id) ? 'Earned '.\Illuminate\Support\Carbon::parse($owned[$b->id]->pivot->awarded_at)->format('j M Y') : $b->description }}</p>
            </div>
        @empty
            <p class="m-0 text-acpm-muted">Badges will appear here soon.</p>
        @endforelse
    </div>
</x-layout.account>
