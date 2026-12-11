<x-layout.account title="My notes">
    @forelse($notes as $courseNotes)
        @php $course = $courseNotes->first()->course; @endphp
        <section class="flex flex-col gap-3">
            <h2 class="h-app">{{ $course?->title }}</h2>
            <div class="grid gap-4" style="grid-template-columns: repeat(auto-fill, minmax(320px, 1fr))">
                @foreach($courseNotes as $n)
                    <article class="card p-6 flex flex-col gap-3">
                        <div class="flex justify-between items-start gap-3">
                            <p class="m-0 font-semibold">{{ $n->notable?->title ?? 'Removed lesson' }}</p>
                            <span class="text-[12px] text-acpm-muted whitespace-nowrap">{{ $n->updated_at->format('j M') }}</span>
                        </div>
                        <p class="m-0 text-[15px] whitespace-pre-line text-acpm-ink line-clamp-6">{{ $n->body }}</p>
                        @if($n->notable)<a href="{{ $n->notable->stepUrl() }}" class="link-strong text-[14px] mt-auto">Open lesson →</a>@endif
                    </article>
                @endforeach
            </div>
        </section>
    @empty
        <div class="card p-10 text-center">
            <p class="m-0 font-heading text-[22px] font-semibold">No notes yet</p>
            <p class="text-acpm-muted mt-2 mb-0">Open any lesson and use the <strong>My notes</strong> tab. Your notes save automatically and appear here.</p>
        </div>
    @endforelse
</x-layout.account>
