@props(['active' => null])
@php
    $items = \App\Models\Menu::tree('header')->filter->visibleTo();
    $logo = setting('logo') ? media_url(setting('logo')) : asset('images/acpm-training-hub-logo.png');
    $contactUrl = setting('header_cta_url') ?: route('contact');
    $contactLabel = setting('header_cta_label', 'Contact us');
    $isActive = function ($item) use ($active) {
        if ($active && \Illuminate\Support\Str::slug($item->label) === $active) return true;
        if ($item->children->isNotEmpty()) return $item->children->contains(fn ($c) => $c->isActive());
        return $item->isActive();
    };
@endphp
<header class="acpm-nav relative z-40 w-full bg-white border-b border-[#D5DAE1] font-body" x-data="{ mobile: false }" @keydown.escape.window="mobile=false">
    <nav aria-label="Main" class="flex items-stretch justify-between min-h-[78px] lg:min-h-[98px]">
        <a href="{{ route('home') }}" aria-label="{{ setting('site_name', 'ACPM Training Hub') }} home" class="flex items-center px-4 py-3 lg:flex-1">
            <img src="{{ $logo }}" alt="ACPM Training Hub – Association of Construction Project Managers" class="h-[52px] lg:h-[66px] w-auto block" width="170" height="66">
        </a>

        {{-- Desktop menu --}}
        <div class="hidden xl:flex flex-[0_1_auto] flex-wrap items-center justify-center gap-x-[18px] gap-y-1 px-4 py-3 text-[20px] font-bold uppercase tracking-[.2px] leading-[1.2]">
            @foreach($items as $item)
                @if($item->children->isNotEmpty())
                    <div class="relative" x-data="{ open: false }" @mouseenter="open=true" @mouseleave="open=false" @click.outside="open=false">
                        <button type="button" @click="open=!open" :aria-expanded="open.toString()"
                                class="nl flex items-center gap-1.5 bg-transparent border-0 border-b-2 py-[6px] pb-[4px] uppercase cursor-pointer {{ $isActive($item) ? 'on text-acpm-nav-active border-acpm-nav-active' : 'text-acpm-navy border-transparent' }}">
                            {{ $item->label }}
                            <svg aria-hidden="true" width="18" height="18" viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="3.2" class="transition-transform" :class="open && 'rotate-180'"><path d="M4 7l6 6 6-6"/></svg>
                        </button>
                        <div x-show="open" x-cloak x-transition.opacity.duration.150ms
                             class="acpm-dd absolute top-full left-[-20px] pt-2 w-[360px]">
                            <div class="bg-white border border-[#D5DAE1] border-t-[3px] border-t-acpm-nav-active shadow-[0_16px_40px_rgba(1,45,107,.14)] flex flex-col normal-case font-semibold tracking-normal">
                                @foreach($item->children as $child)
                                    <a href="{{ $child->href }}" @if($child->new_tab) target="_blank" rel="noopener" @endif class="px-5 py-3 text-[15px] border-b border-[#EEF1F5] last:border-b-0 {{ $loop->first && str_contains(strtoupper($child->label), 'ALL') ? 'uppercase font-bold' : '' }}">{{ $child->label }}</a>
                                @endforeach
                            </div>
                        </div>
                    </div>
                @else
                    <a href="{{ $item->href }}" @if($item->new_tab) target="_blank" rel="noopener" @endif class="nl {{ $isActive($item) ? 'on' : '' }}">{{ $item->label }}</a>
                @endif
            @endforeach

            @auth
                <form method="POST" action="{{ route('logout') }}" class="contents">@csrf
                    <button class="nl bg-transparent border-0 border-b-2 border-transparent py-[6px] pb-[4px] uppercase cursor-pointer text-acpm-navy">Logout</button>
                </form>
            @endauth
        </div>

        <div class="flex lg:flex-1 justify-end items-stretch">
            @if(($cartCount ?? 0) > 0)
                <a href="{{ route('cart') }}" class="hidden sm:flex items-center px-5 text-acpm-navy hover:text-acpm-nav-active relative" aria-label="Cart, {{ $cartCount }} items">
                    <svg width="26" height="26" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" aria-hidden="true"><path d="M3 4h2l2.4 11.2a1 1 0 0 0 1 .8h9.2a1 1 0 0 0 1-.8L20 8H6.2"/><circle cx="9.5" cy="20" r="1.4"/><circle cx="17" cy="20" r="1.4"/></svg>
                    <span class="absolute top-[22px] lg:top-[30px] right-3 min-w-5 h-5 px-1 bg-acpm-gold text-acpm-ink text-[11px] font-bold flex items-center justify-center rounded-full">{{ $cartCount }}</span>
                </a>
            @endif
            <button type="button" class="hidden md:flex items-center px-4 text-acpm-navy hover:text-acpm-nav-active" @click="$dispatch('open-palette')" aria-label="Search (Ctrl+K)" title="Search (Ctrl+K)">
                <svg width="24" height="24" viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><circle cx="9" cy="9" r="6"/><path d="m14 14 4 4"/></svg>
            </button>
            <a href="{{ $contactUrl }}" class="hidden xl:flex items-center justify-center px-9 min-h-[98px] bg-acpm-navy text-white text-[20px] font-bold uppercase no-underline hover:bg-acpm-navy-dark hover:text-white">{{ $contactLabel }}</a>
            <button type="button" class="xl:hidden flex items-center justify-center w-[78px] bg-acpm-navy text-white" @click="mobile=true" aria-label="Open menu" :aria-expanded="mobile.toString()">
                <svg width="28" height="28" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" aria-hidden="true"><path d="M3 6h18M3 12h18M3 18h18"/></svg>
            </button>
        </div>
    </nav>

    {{-- Mobile off-canvas (slides from the left) --}}
    <div x-show="mobile" x-cloak class="xl:hidden fixed inset-0 z-50" role="dialog" aria-modal="true" aria-label="Menu">
        <div class="absolute inset-0 bg-acpm-ink/60" @click="mobile=false" x-show="mobile" x-transition.opacity></div>
        <div class="absolute inset-y-0 left-0 w-[86%] max-w-[380px] bg-white flex flex-col shadow-2xl"
             x-show="mobile" x-transition:enter="transition duration-200" x-transition:enter-start="-translate-x-full" x-transition:leave="transition duration-150" x-transition:leave-end="-translate-x-full">
            <div class="flex items-center justify-between px-4 py-3 border-b border-acpm-line">
                <img src="{{ $logo }}" alt="" class="h-12 w-auto">
                <button type="button" @click="mobile=false" class="w-11 h-11 flex items-center justify-center text-acpm-navy" aria-label="Close menu">
                    <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4"><path d="M6 6l12 12M18 6 6 18"/></svg>
                </button>
            </div>
            <div class="flex-1 overflow-y-auto py-2 text-acpm-navy font-bold uppercase text-[17px]">
                @foreach($items as $item)
                    @if($item->children->isNotEmpty())
                        <div x-data="{ open: {{ $isActive($item) ? 'true' : 'false' }} }" class="border-b border-acpm-line">
                            <button type="button" @click="open=!open" class="w-full flex justify-between items-center px-5 py-4 uppercase {{ $isActive($item) ? 'text-acpm-nav-active' : '' }}" :aria-expanded="open.toString()">
                                {{ $item->label }}
                                <svg width="18" height="18" viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="3" :class="open && 'rotate-180'"><path d="M4 7l6 6 6-6"/></svg>
                            </button>
                            <div x-show="open" x-collapse class="bg-acpm-surface normal-case font-semibold text-[15px]">
                                @foreach($item->children as $child)
                                    <a href="{{ $child->href }}" class="block px-7 py-3 text-acpm-navy no-underline border-t border-acpm-line">{{ $child->label }}</a>
                                @endforeach
                            </div>
                        </div>
                    @else
                        <a href="{{ $item->href }}" class="block px-5 py-4 border-b border-acpm-line no-underline {{ $isActive($item) ? 'text-acpm-nav-active' : 'text-acpm-navy' }}">{{ $item->label }}</a>
                    @endif
                @endforeach
                @if(($cartCount ?? 0) > 0)
                    <a href="{{ route('cart') }}" class="block px-5 py-4 border-b border-acpm-line no-underline text-acpm-navy">Cart ({{ $cartCount }})</a>
                @endif
                @auth
                    <form method="POST" action="{{ route('logout') }}">@csrf<button class="w-full text-left px-5 py-4 border-b border-acpm-line uppercase">Logout</button></form>
                @endauth
            </div>
            <a href="{{ $contactUrl }}" class="block w-full bg-acpm-navy text-white text-center py-5 text-[18px] font-bold uppercase no-underline hover:bg-acpm-navy-dark hover:text-white">{{ $contactLabel }}</a>
        </div>
    </div>
</header>
