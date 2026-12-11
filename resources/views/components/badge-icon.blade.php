@props(['badge', 'earned' => false, 'size' => 'sm'])
@php $big = $size === 'lg'; @endphp
<div class="flex flex-col items-center gap-2 text-center" title="{{ $badge->name }}: {{ $badge->description }}">
    <span class="{{ $big ? 'w-[76px] h-[76px]' : 'w-[52px] h-[52px]' }} rounded-full flex items-center justify-center {{ $earned ? 'bg-acpm-navy text-acpm-gold-light ring-4 ring-acpm-gold/40' : 'bg-acpm-line text-acpm-muted opacity-60' }}">
        @switch($badge->icon)
            @case('flame')<svg width="{{ $big ? 32 : 22 }}" height="{{ $big ? 32 : 22 }}" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M12 22c4 0 7-3 7-7 0-5-5-7-5-12-3 2-5 5-5 8-1-1-2-2-2-4-2 2-2 5-2 8 0 4 3 7 7 7z"/></svg>@break
            @case('star')<svg width="{{ $big ? 32 : 22 }}" height="{{ $big ? 32 : 22 }}" viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="1.6"><path d="M10 2.5 12.3 7l5 .7-3.6 3.5.9 5-4.6-2.4-4.6 2.4.9-5L2.7 7.7l5-.7z"/></svg>@break
            @case('target')<svg width="{{ $big ? 32 : 22 }}" height="{{ $big ? 32 : 22 }}" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><circle cx="12" cy="12" r="9"/><circle cx="12" cy="12" r="5"/><circle cx="12" cy="12" r="1.5"/></svg>@break
            @case('book')<svg width="{{ $big ? 32 : 22 }}" height="{{ $big ? 32 : 22 }}" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M4 4h6a3 3 0 0 1 2 1 3 3 0 0 1 2-1h6v15h-6a2 2 0 0 0-2 1 2 2 0 0 0-2-1H4z"/></svg>@break
            @case('chat')<svg width="{{ $big ? 32 : 22 }}" height="{{ $big ? 32 : 22 }}" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M4 5h16v11H9l-5 4z"/></svg>@break
            @default<svg width="{{ $big ? 32 : 22 }}" height="{{ $big ? 32 : 22 }}" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><circle cx="12" cy="9" r="6"/><path d="m8.5 14-1.5 8 5-3 5 3-1.5-8"/></svg>
        @endswitch
    </span>
    <span class="text-[12px] font-semibold leading-tight {{ $earned ? 'text-acpm-ink' : 'text-acpm-muted' }}">{{ $badge->name }}</span>
</div>
