<div>
    <section class="bg-acpm-surface border-b border-acpm-line">
        <div class="container-site pt-14 pb-12 flex flex-col gap-4">
            <x-breadcrumb :items="$current ? [['Programmes', route('catalogue')], [$current->name, null]] : [['Programmes', null]]" />
            <h1 class="h-page">{{ $current?->name ?? 'All programmes' }}</h1>
            <p class="m-0 max-w-[620px] text-acpm-muted text-[18px]">{{ $current?->description ?: 'Competency-aligned CPD for built-environment professionals. Every completed programme comes with a verifiable PrivySeal certificate.' }}</p>
            <div class="flex flex-wrap gap-3 pt-3">
                <label class="flex-[1_1_360px] flex items-center gap-2.5 bg-white border border-acpm-line-strong px-5 h-[52px] focus-within:border-acpm-navy">
                    <svg aria-hidden="true" width="18" height="18" viewBox="0 0 20 20" fill="none" stroke="#4A5A6E" stroke-width="2"><circle cx="9" cy="9" r="6"/><path d="m14 14 4 4"/></svg>
                    <span class="sr-only">Search programmes</span>
                    <input type="search" wire:model.live.debounce.300ms="q" placeholder="Search programmes, topics or facilitators" class="flex-1 border-0 outline-none bg-transparent text-acpm-ink">
                    <span wire:loading wire:target="q" class="w-4 h-4 border-2 border-acpm-line-strong border-t-acpm-navy rounded-full animate-spin"></span>
                </label>
                <label class="flex items-center gap-2.5 bg-white border border-acpm-line-strong px-5 h-[52px] text-[15px] text-acpm-muted">Sort by
                    <select wire:model.live="sort" class="border-0 bg-transparent text-acpm-ink font-semibold outline-none cursor-pointer">
                        <option value="order">Recommended</option>
                        <option value="newest">Newest</option>
                        <option value="cpd">CPD credits</option>
                        <option value="price">Price: low to high</option>
                        <option value="title">A–Z</option>
                    </select>
                </label>
            </div>
        </div>
    </section>

    <section>
        <div class="container-site pt-12 pb-24 flex flex-wrap items-start gap-10">
            <aside aria-label="Filters" class="flex-[1_1_260px] lg:max-w-[300px] flex flex-col gap-7 lg:sticky lg:top-6" x-data="{ open: window.innerWidth >= 1024 }">
                <button type="button" class="lg:hidden btn btn-outline w-full justify-between" @click="open=!open" :aria-expanded="open.toString()">
                    Filters <span x-text="open ? '−' : '+'"></span>
                </button>
                <div x-show="open" x-collapse class="flex flex-col gap-7">
                    <div class="flex flex-col gap-1">
                        <p class="m-0 mb-2 text-[13px] font-semibold tracking-[1px] text-acpm-muted">CATEGORY</p>
                        <button type="button" wire:click="pick('')" aria-pressed="{{ $current ? 'false' : 'true' }}"
                                class="text-left text-[15px] px-3.5 py-2.5 flex justify-between gap-3 {{ ! $current ? 'bg-acpm-navy text-white font-semibold' : 'text-acpm-ink hover:bg-acpm-surface' }}">
                            <span>All programmes</span><span class="opacity-70 text-[13px]">{{ $total }}</span>
                        </button>
                        @foreach($categories as $cat)
                            <button type="button" wire:click="pick('{{ $cat->slug }}')" aria-pressed="{{ $current?->id === $cat->id ? 'true' : 'false' }}"
                                    class="text-left text-[15px] px-3.5 py-2.5 flex justify-between gap-3 {{ $current?->id === $cat->id ? 'bg-acpm-navy text-white font-semibold' : 'text-acpm-ink hover:bg-acpm-surface' }}">
                                <span>{{ $cat->name }}</span><span class="opacity-70 text-[13px]">{{ $cat->courses_count }}</span>
                            </button>
                        @endforeach
                    </div>
                    <div class="flex flex-col gap-2.5 border-t border-acpm-line pt-6">
                        <p class="m-0 mb-1 text-[13px] font-semibold tracking-[1px] text-acpm-muted">PRICE</p>
                        <label class="flex items-center gap-2.5 text-[15px] cursor-pointer"><input type="checkbox" wire:model.live="free" class="check">Free</label>
                        <label class="flex items-center gap-2.5 text-[15px] cursor-pointer"><input type="checkbox" wire:model.live="paid" class="check">Paid</label>
                    </div>
                    <div class="flex flex-col gap-2.5 border-t border-acpm-line pt-6">
                        <p class="m-0 mb-1 text-[13px] font-semibold tracking-[1px] text-acpm-muted">FORMAT</p>
                        <select wire:model.live="format" class="field !min-h-[44px] !py-2">
                            <option value="">All formats</option>
                            @foreach(\App\Models\Course::FORMATS as $k => $v)<option value="{{ $k }}">{{ $v }}</option>@endforeach
                        </select>
                    </div>
                    @if($current || $q || $free || $paid || $format)
                        <button type="button" wire:click="clear" class="text-left text-[14px] font-semibold text-acpm-link">Clear all filters</button>
                    @endif
                </div>
            </aside>

            <div class="flex-[999_1_560px] min-w-0 flex flex-col gap-6">
                <p class="m-0 text-acpm-muted text-[15px]">
                    Showing {{ $courses->total() }} {{ \Illuminate\Support\Str::plural('programme', $courses->total()) }} in <strong class="text-acpm-ink">{{ $current?->name ?? 'All programmes' }}</strong>
                    @if($q) matching “<strong class="text-acpm-ink">{{ $q }}</strong>” @endif
                </p>
                <div class="grid gap-6 transition-opacity" wire:loading.class="opacity-50" style="grid-template-columns: repeat(auto-fill, minmax(240px, 1fr))">
                    @forelse($courses as $course)
                        <x-course-card :course="$course" :index="$loop->index" wire:key="c{{ $course->id }}" />
                    @empty
                        @if($current && ! $current->courses_count)
                            {{-- a category with nothing published yet: shown until its first programme is published --}}
                            <div class="col-span-full card p-12 text-center flex flex-col items-center gap-3">
                                <svg aria-hidden="true" width="40" height="40" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" class="text-acpm-gold"><circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/></svg>
                                <p class="font-heading text-[26px] font-semibold m-0">{{ setting('coming_soon_title', 'Coming Soon') ?: 'Coming Soon' }}</p>
                                @if($text = setting('coming_soon_text', 'New programmes in this category are on the way. Please check back soon.'))<p class="text-acpm-muted m-0 max-w-[460px]">{{ $text }}</p>@endif
                                <button type="button" wire:click="clear" class="btn btn-outline btn-sm mt-2">See all programmes</button>
                            </div>
                        @else
                        <div class="col-span-full card p-10 text-center">
                            <p class="font-heading text-[22px] font-semibold m-0">No programmes found</p>
                            <p class="text-acpm-muted mt-2 mb-5">Try a different search term or clear your filters.</p>
                            <button type="button" wire:click="clear" class="btn btn-outline btn-sm">Clear filters</button>
                        </div>
                        @endif
                    @endforelse
                </div>
                {{ $courses->links('components.pagination') }}
            </div>
        </div>
    </section>
</div>
