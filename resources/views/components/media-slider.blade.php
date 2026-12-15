@props(['slides' => [], 'title' => ''])
{{-- One image or video, or a slider when there are more. Swipes natively; players load only on play. --}}
@php $many = count($slides) > 1; @endphp
@if($slides)
<div class="flex flex-col gap-3 min-w-0" role="group" aria-label="{{ $many ? 'Images and videos' : 'Featured media' }}: {{ $title }}"
     @if($many) aria-roledescription="carousel" @endif
     x-data="{
        i: 0, n: {{ count($slides) }}, playing: null,
        go(k) {
            k = (k + this.n) % this.n;
            const t = this.$refs.track, calm = matchMedia('(prefers-reduced-motion: reduce)').matches;
            t.scrollTo({ left: k * t.clientWidth, behavior: calm ? 'auto' : 'smooth' });
        },
        sync() {
            const t = this.$refs.track, k = Math.round(t.scrollLeft / t.clientWidth);
            if (k === this.i) return;
            this.i = k;
            if (this.playing !== k) this.playing = null;
            const strip = this.$refs.strip, thumb = strip?.children[k];
            if (thumb) strip.scrollTo({ left: thumb.offsetLeft - (strip.clientWidth - thumb.clientWidth) / 2, behavior: 'smooth' });
        },
     }"
     @if($many) @resize.window.debounce.150ms="$refs.track.scrollTo({ left: i * $refs.track.clientWidth })" @endif>
    <div class="relative border border-acpm-line bg-acpm-surface">
        <div x-ref="track" @if($many) @scroll.passive="sync()" @keydown.left.prevent="go(i - 1)" @keydown.right.prevent="go(i + 1)" tabindex="0" aria-label="Slides, use the left and right arrow keys" @endif
             class="flex {{ $many ? 'overflow-x-auto snap-x snap-mandatory overscroll-x-contain [scrollbar-width:none] [&::-webkit-scrollbar]:hidden' : '' }}">
            @foreach($slides as $k => $s)
                @php $label = $s['caption'] ?: $title.($many ? ' ('.($k + 1).' of '.count($slides).')' : ''); @endphp
                <figure class="m-0 w-full flex-none min-w-0 snap-center snap-always" @if($many) :inert="i !== {{ $k }}" @endif>
                    @if($s['type'] === 'image')
                        <img src="{{ $s['src'] }}" alt="{{ $label }}" @if($k) loading="lazy" @endif decoding="async"
                             class="block w-full {{ $many ? 'aspect-video object-contain' : 'h-auto max-h-[640px] object-contain' }}">
                    @else
                        <div class="relative aspect-video bg-acpm-video">
                            <template x-if="playing === {{ $k }}">
                                @if($s['provider'] === 'file')
                                    <video src="{{ $s['src'] }}" controls autoplay playsinline controlslist="nodownload" class="absolute inset-0 w-full h-full object-contain" aria-label="{{ $label }}"></video>
                                @else
                                    <iframe src="{{ $s['src'] }}" title="{{ $label }}" class="absolute inset-0 w-full h-full border-0" allow="autoplay; encrypted-media; picture-in-picture; fullscreen" allowfullscreen referrerpolicy="strict-origin-when-cross-origin"></iframe>
                                @endif
                            </template>
                            <button type="button" x-show="playing !== {{ $k }}" @click="playing = {{ $k }}" aria-label="Play video: {{ $label }}" class="group absolute inset-0 w-full h-full p-0 border-0 bg-transparent cursor-pointer">
                                @if($s['poster'])
                                    <img src="{{ $s['poster'] }}" alt="" @if($k) loading="lazy" @endif class="absolute inset-0 w-full h-full object-contain">
                                @elseif($s['provider'] === 'file')
                                    <video src="{{ $s['src'] }}#t=0.5" preload="metadata" muted playsinline tabindex="-1" aria-hidden="true" class="absolute inset-0 w-full h-full object-contain pointer-events-none"></video>
                                @endif
                                <span class="absolute left-1/2 top-1/2 -translate-x-1/2 -translate-y-1/2 w-[72px] h-[72px] flex items-center justify-center bg-acpm-navy text-white group-hover:bg-acpm-navy-dark">
                                    <svg aria-hidden="true" width="28" height="28" viewBox="0 0 20 20" fill="currentColor"><path d="M6 3.5v13l11-6.5z"/></svg>
                                </span>
                            </button>
                        </div>
                    @endif
                </figure>
            @endforeach
        </div>
    </div>
    @if(collect($slides)->contains(fn ($s) => filled($s['caption'])))
        <p class="m-0 text-[14px] text-acpm-muted min-h-[1.5em]">
            @foreach($slides as $k => $s)<span x-show="i === {{ $k }}" @if($k) x-cloak @endif>{{ $s['caption'] }}</span>@endforeach
        </p>
    @endif
    @if($many)
        <div class="flex items-center gap-2 sm:gap-3">
            <button type="button" @click="go(i - 1)" aria-label="Previous" class="flex-none w-11 h-11 flex items-center justify-center bg-white text-acpm-navy border border-acpm-line-strong hover:bg-acpm-surface">
                <svg aria-hidden="true" width="20" height="20" viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="2"><path d="M12.5 4 6.5 10l6 6"/></svg>
            </button>
            <div x-ref="strip" class="relative flex-1 min-w-0 flex gap-2 overflow-x-auto">
                @foreach($slides as $k => $s)
                    @php $thumb = $s['type'] === 'image' ? $s['src'] : $s['poster']; @endphp
                    <button type="button" @click="go({{ $k }})" :aria-current="(i === {{ $k }}).toString()" aria-label="Show {{ $s['type'] }} {{ $k + 1 }}"
                            class="relative flex-none w-24 h-[54px] p-0 bg-acpm-video border-2" :class="i === {{ $k }} ? 'border-acpm-navy' : 'border-transparent opacity-70 hover:opacity-100'">
                        @if($thumb)<img src="{{ $thumb }}" alt="" loading="lazy" class="w-full h-full object-cover">@endif
                        @if($s['type'] === 'video')<svg aria-hidden="true" width="22" height="22" viewBox="0 0 20 20" class="absolute inset-0 m-auto text-white" fill="currentColor"><rect width="20" height="20" fill="#012D6B"/><path d="M7 5v10l8-5z"/></svg>@endif
                    </button>
                @endforeach
            </div>
            <span class="flex-none text-[14px] text-acpm-muted tabular-nums" aria-live="polite"><span x-text="i + 1">1</span> / {{ count($slides) }}</span>
            <button type="button" @click="go(i + 1)" aria-label="Next" class="flex-none w-11 h-11 flex items-center justify-center bg-white text-acpm-navy border border-acpm-line-strong hover:bg-acpm-surface">
                <svg aria-hidden="true" width="20" height="20" viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="2"><path d="M7.5 4l6 6-6 6"/></svg>
            </button>
        </div>
    @endif
</div>
@endif
