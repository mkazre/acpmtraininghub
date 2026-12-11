<x-layout.account title="Saved" heading="Saved for later">
    <section class="flex flex-col gap-4">
        <h2 class="h-app">Wishlist</h2>
        @if($wishlist->isNotEmpty())
            <div class="grid gap-6" style="grid-template-columns: repeat(auto-fill, minmax(260px, 1fr))">
                @foreach($wishlist as $c)<x-course-card :course="$c" :index="$loop->index" />@endforeach
            </div>
        @else
            <p class="m-0 text-acpm-muted">Use <strong>Save for later</strong> on any programme to add it here.</p>
        @endif
    </section>
    <section class="flex flex-col gap-4">
        <h2 class="h-app">Bookmarked lessons</h2>
        @if($bookmarks->isNotEmpty())
            <div class="bg-white border border-acpm-line">
                @foreach($bookmarks as $b)
                    <a href="{{ $b->bookmarkable->stepUrl() }}" class="flex justify-between items-center gap-4 px-6 py-4 border-b border-acpm-line last:border-0 text-acpm-ink no-underline hover:bg-acpm-surface">
                        <span class="min-w-0"><span class="block font-semibold truncate">{{ $b->bookmarkable->title }}</span><span class="block text-[14px] text-acpm-muted truncate">{{ $b->bookmarkable->getCourse()->title }}</span></span>
                        <span class="text-acpm-link font-semibold text-[14px] shrink-0">Open →</span>
                    </a>
                @endforeach
            </div>
        @else
            <p class="m-0 text-acpm-muted">Bookmark lessons with the ribbon icon next to the lesson title.</p>
        @endif
    </section>
</x-layout.account>
