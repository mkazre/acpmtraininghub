@php
    $fmt = fn ($n) => rtrim(rtrim(number_format((float) $n, 2), '0'), '.');
    $total = $entries->sum('credits');
    $pct = $target ? min(100, (int) round($total / $target * 100)) : 0;
    $bySource = $entries->groupBy('source')->map->sum('credits');
@endphp
<x-layout.account title="CPD record" heading="My CPD record">
    <x-slot:actions>
        <form method="GET" class="flex gap-2">
            <select name="year" class="field !min-h-[48px] !w-auto" onchange="this.form.submit()" aria-label="CPD cycle">
                @foreach($years as $y)<option value="{{ $y }}" @selected($y == $year)>{{ $y }} cycle</option>@endforeach
            </select>
            <a href="{{ route('my-learning.cpd-pdf', ['year' => $year]) }}" class="btn btn-primary btn-md">Download PDF</a>
        </form>
    </x-slot:actions>

    <div class="grid gap-4" style="grid-template-columns: repeat(auto-fit, minmax(220px, 1fr))">
        <div class="card p-7 flex items-center gap-6 sm:col-span-2">
            <div class="relative w-[110px] h-[110px] shrink-0">
                <svg viewBox="0 0 36 36" class="w-full h-full -rotate-90" aria-hidden="true"><circle cx="18" cy="18" r="15.9" fill="none" stroke="#DDE3EA" stroke-width="3"/><circle cx="18" cy="18" r="15.9" fill="none" stroke="#17663A" stroke-width="3" stroke-dasharray="{{ $pct }} 100"/></svg>
                <span class="absolute inset-0 flex items-center justify-center font-heading font-semibold text-[24px]">{{ $pct }}%</span>
            </div>
            <div>
                <p class="eyebrow">{{ $year }} cycle</p>
                <p class="m-0 font-heading text-[34px] font-semibold leading-tight">{{ $fmt($total) }} <span class="text-[20px] text-acpm-muted font-normal">of {{ $target }} credits</span></p>
                <p class="m-0 text-acpm-muted text-[15px]">{{ $total >= $target ? 'Target met — well done.' : $fmt(max(0, $target - $total)).' credits to go.' }} <a href="{{ route('account.profile') }}#cpd">Change target</a></p>
            </div>
        </div>
        @foreach(['course' => 'Programmes', 'live_session' => 'Live sessions', 'manual' => 'Other activities'] as $k => $label)
            <div class="card p-6"><p class="m-0 text-[14px] text-acpm-muted">{{ $label }}</p><p class="m-0 font-heading text-[32px] font-semibold">{{ $fmt($bySource[$k] ?? 0) }}</p></div>
        @endforeach
    </div>

    <div class="overflow-x-auto bg-white border border-acpm-line">
        <table class="table-acpm min-w-[640px]">
            <thead><tr><th>Date</th><th>Activity</th><th>Type</th><th class="!text-right">Credits</th></tr></thead>
            <tbody>
                @forelse($entries as $e)
                    <tr>
                        <td class="text-acpm-muted whitespace-nowrap">{{ $e->awarded_at->format('j M Y') }}</td>
                        <td class="font-semibold">{{ $e->description ?? $e->course?->title ?? $e->liveSession?->title }}</td>
                        <td><span class="chip chip-muted">{{ ['course' => 'Programme', 'live_session' => 'Live session', 'manual' => 'Manual', 'import' => 'Imported'][$e->source] ?? ucfirst($e->source) }}</span></td>
                        <td class="text-right font-semibold">{{ $fmt($e->credits) }}</td>
                    </tr>
                @empty
                    <tr><td colspan="4" class="text-center text-acpm-muted !py-10">No CPD recorded for {{ $year }} yet.</td></tr>
                @endforelse
            </tbody>
            @if($entries->isNotEmpty())
                <tfoot><tr><td colspan="3" class="font-semibold !border-t !border-acpm-line">Total</td><td class="text-right font-bold !border-t !border-acpm-line">{{ $fmt($total) }}</td></tr></tfoot>
            @endif
        </table>
    </div>
</x-layout.account>
