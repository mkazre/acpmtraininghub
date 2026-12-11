<x-filament-panels::page>
<style>
    .rp-bar { display: flex; flex-wrap: wrap; gap: 10px; align-items: end; background: #fff; border: 1px solid #E3E7ED; padding: 14px 16px; }
    .dark .rp-bar, .dark .rp-card, .dark .rp-table { background: rgb(24 24 27); border-color: rgba(255,255,255,.1); }
    .rp-bar label { display: flex; flex-direction: column; gap: 4px; font-size: 12px; font-weight: 600; color: #64748B; }
    .rp-bar input, .rp-bar select { border: 1px solid #CBD5E1; padding: 7px 9px; font-size: 14px; background: transparent; color: inherit; min-width: 150px; }
    .rp-chip { border: 1px solid #CBD5E1; background: transparent; padding: 7px 12px; font-size: 13px; font-weight: 600; cursor: pointer; color: inherit; }
    .rp-chip:hover { border-color: #012D6B; }
    .rp-kpis { display: grid; grid-template-columns: repeat(auto-fit, minmax(180px, 1fr)); gap: 12px; }
    .rp-card { background: #fff; border: 1px solid #E3E7ED; border-top: 3px solid #012D6B; padding: 16px 18px; }
    .rp-card:nth-child(even) { border-top-color: #A29061; }
    .rp-card p { margin: 0; font-size: 12.5px; color: #64748B; font-weight: 600; text-transform: uppercase; letter-spacing: .4px; }
    .rp-card strong { display: block; font-family: 'Source Sans 3', sans-serif; font-size: 30px; font-weight: 700; margin-top: 4px; }
    .rp-grid { display: grid; grid-template-columns: 2fr 1fr; gap: 16px; }
    @media (max-width: 1200px) { .rp-grid { grid-template-columns: 1fr; } }
    .rp-table { background: #fff; border: 1px solid #E3E7ED; overflow-x: auto; }
    .rp-table h3 { margin: 0; padding: 14px 16px; font-size: 15px; font-weight: 700; border-bottom: 1px solid #E3E7ED; }
    .rp-table table { width: 100%; border-collapse: collapse; font-size: 13.5px; }
    .rp-table th { text-align: left; padding: 10px 16px; font-size: 12px; text-transform: uppercase; letter-spacing: .4px; color: #64748B; border-bottom: 1px solid #E3E7ED; }
    .rp-table td { padding: 10px 16px; border-bottom: 1px solid #F1F5F9; }
    .dark .rp-table td, .dark .rp-table th, .dark .rp-table h3 { border-color: rgba(255,255,255,.06); }
    .rp-prog { height: 6px; background: #E3E7ED; width: 110px; display: inline-block; vertical-align: middle; margin-right: 8px; }
    .rp-prog span { display: block; height: 100%; background: #012D6B; }
    .num { text-align: right !important; font-variant-numeric: tabular-nums; }
</style>

<div class="rp-bar">
    <label>From<input type="date" wire:model.live="from"></label>
    <label>To<input type="date" wire:model.live="to"></label>
    <label>Programme
        <select wire:model.live="course">
            <option value="">All programmes</option>
            @foreach($courses as $id => $t)<option value="{{ $id }}">{{ \Illuminate\Support\Str::limit($t, 50) }}</option>@endforeach
        </select>
    </label>
    <button type="button" class="rp-chip" wire:click="preset(30)">30 days</button>
    <button type="button" class="rp-chip" wire:click="preset(90)">90 days</button>
    <button type="button" class="rp-chip" wire:click="preset(365)">12 months</button>
    <span wire:loading style="font-size:13px;color:#64748B">Updating…</span>
</div>

<div class="rp-kpis">
    <div class="rp-card"><p>Enrolments</p><strong>{{ number_format($enrolments) }}</strong></div>
    <div class="rp-card"><p>Completions</p><strong>{{ number_format($completions) }}</strong></div>
    <div class="rp-card"><p>Revenue (incl. VAT)</p><strong>{{ \App\Support\Money::format($revenue) }}</strong></div>
    <div class="rp-card"><p>Paid orders</p><strong>{{ number_format($orders) }}</strong></div>
    <div class="rp-card"><p>CPD credits awarded</p><strong>{{ rtrim(rtrim(number_format($cpd, 1), '0'), '.') ?: 0 }}</strong></div>
    <div class="rp-card"><p>Avg quiz score</p><strong>{{ $avgScore !== null ? round($avgScore).'%' : '—' }}</strong></div>
    <div class="rp-card"><p>Quiz pass rate</p><strong>{{ $passRate !== null ? $passRate.'%' : '—' }}</strong></div>
</div>

<div class="rp-grid">
    <div class="rp-table">
        <h3>Programme performance</h3>
        <table>
            <thead><tr><th>Programme</th><th class="num">Enrolled</th><th class="num">Completed</th><th>Avg progress (all time)</th><th class="num">Learners</th></tr></thead>
            <tbody>
            @forelse($perCourse as $c)
                <tr>
                    <td style="font-weight:600">{{ $c->title }}</td>
                    <td class="num">{{ $c->enrolled }}</td>
                    <td class="num">{{ $c->completed }}</td>
                    <td><span class="rp-prog"><span style="width: {{ round($c->avg_progress ?? 0) }}%"></span></span>{{ round($c->avg_progress ?? 0) }}%</td>
                    <td class="num">{{ $c->total_learners }}</td>
                </tr>
            @empty
                <tr><td colspan="5" style="text-align:center;color:#64748B;padding:30px">No data for this period.</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
    <div class="rp-table">
        <h3>Quiz analytics</h3>
        <table>
            <thead><tr><th>Quiz</th><th class="num">Attempts</th><th class="num">Avg</th><th class="num">Pass</th></tr></thead>
            <tbody>
            @forelse($quizzes as $q)
                <tr><td>{{ \Illuminate\Support\Str::limit($q->title, 36) }}</td><td class="num">{{ $q->attempts }}</td><td class="num">{{ round($q->avg_score) }}%</td><td class="num">{{ $q->attempts ? round($q->passes / $q->attempts * 100) : 0 }}%</td></tr>
            @empty
                <tr><td colspan="4" style="text-align:center;color:#64748B;padding:30px">No quiz attempts in this period.</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
</div>
</x-filament-panels::page>
