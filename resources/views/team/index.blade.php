<x-layout.account title="My team" heading="Team dashboard">
    <div class="grid gap-5" style="grid-template-columns: repeat(auto-fill, minmax(320px, 1fr))">
        @forelse($groups as $g)
            <a href="{{ route('team.show', $g) }}" class="card card-hover p-7 flex flex-col gap-3 no-underline text-acpm-ink hover:text-acpm-ink">
                <p class="m-0 font-heading text-[22px] font-semibold">{{ $g->name }}</p>
                <p class="m-0 text-acpm-muted text-[15px]">{{ $g->courses->pluck('title')->implode(', ') }}</p>
                <p class="m-0 text-[14px]"><strong>{{ $g->members_count }}</strong>{{ $g->seats ? ' of '.$g->seats : '' }} seats assigned</p>
            </a>
        @empty
            <p class="text-acpm-muted">You do not manage any teams yet. Buy multiple seats of a programme to create one.</p>
        @endforelse
    </div>
</x-layout.account>
