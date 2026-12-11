@auth
    @php
        $u = auth()->user();
        $earned = $u->cpdForCycle();
        $target = $u->cpdTarget();
        $pct = $target ? min(100, (int) round($earned / $target * 100)) : 0;
    @endphp
    <div class="card p-7 flex flex-wrap items-center gap-8">
        <div class="relative w-[120px] h-[120px] shrink-0">
            <svg viewBox="0 0 36 36" class="w-full h-full -rotate-90" aria-hidden="true">
                <circle cx="18" cy="18" r="15.9" fill="none" stroke="#DDE3EA" stroke-width="3"/>
                <circle cx="18" cy="18" r="15.9" fill="none" stroke="#17663A" stroke-width="3" stroke-dasharray="{{ $pct }} 100"/>
            </svg>
            <span class="absolute inset-0 flex items-center justify-center font-heading font-semibold text-[24px]">{{ $pct }}%</span>
        </div>
        <div class="flex-1 min-w-[200px]">
            <p class="eyebrow">CPD cycle {{ now()->year }}</p>
            <p class="m-0 font-heading text-[30px] font-semibold">{{ rtrim(rtrim(number_format($earned, 2), '0'), '.') }} of {{ $target }} credits</p>
            <a href="{{ route('my-learning.cpd') }}" class="link-strong">View CPD record →</a>
        </div>
    </div>
@endauth
