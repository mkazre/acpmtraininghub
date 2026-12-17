@php $fmt = fn ($n) => rtrim(rtrim(number_format((float) $n, 2), '0'), '.'); $total = $entries->sum('credits'); @endphp
<!DOCTYPE html>
<html><head><meta charset="utf-8"><style>
    @page { margin: 40px 44px; }
    body { font-family: DejaVu Sans, sans-serif; color: #12263F; font-size: 11px; }
    .head { border-bottom: 3px solid #A29061; padding-bottom: 14px; margin-bottom: 22px; }
    h1 { font-size: 22px; margin: 18px 0 4px; color: #012D6B; }
    .muted { color: #4A5A6E; }
    table { width: 100%; border-collapse: collapse; margin-top: 18px; }
    th { background: #F5F7FA; text-align: left; font-size: 9px; letter-spacing: .6px; text-transform: uppercase; color: #4A5A6E; padding: 8px; border-bottom: 1px solid #E3E7ED; }
    td { padding: 8px; border-bottom: 1px solid #E3E7ED; }
    .right { text-align: right; }
    .box { display: inline-block; width: 31%; border: 1px solid #E3E7ED; padding: 10px; margin-right: 1.5%; }
    .box b { font-size: 18px; display: block; }
    .foot { position: fixed; bottom: -20px; left: 0; right: 0; font-size: 8px; color: #4A5A6E; text-align: center; }
</style></head><body>
<div class="head">
    @if($logo)<img src="{{ $logo }}" style="height:46px">@endif
    <h1>CPD record – {{ $year }} cycle</h1>
    <div class="muted">{{ $user->name }} · {{ $user->email }}@if($user->member_no) · Member no. {{ $user->member_no }}@endif @if($idNumber) · ID no. {{ $idNumber }}@endif @if($user->council) · {{ $user->council }} {{ $user->council_reg_no }}@endif</div>
</div>
<div>
    <div class="box"><span class="muted">Credits earned</span><b>{{ $fmt($total) }}</b></div>
    <div class="box"><span class="muted">Cycle target</span><b>{{ $target }}</b></div>
    <div class="box"><span class="muted">Status</span><b>{{ $total >= $target ? 'Target met' : 'In progress' }}</b></div>
</div>
<table>
    <thead><tr><th>Date</th><th>Activity</th><th>Type</th><th class="right">Credits</th></tr></thead>
    <tbody>
        @forelse($entries as $e)
            <tr><td>{{ $e->awarded_at->format('d M Y') }}</td><td>{{ $e->description }}</td><td>{{ str_replace('_', ' ', ucfirst($e->source)) }}</td><td class="right">{{ $fmt($e->credits) }}</td></tr>
        @empty
            <tr><td colspan="4">No CPD activity recorded for this cycle.</td></tr>
        @endforelse
        <tr><td colspan="3"><b>Total</b></td><td class="right"><b>{{ $fmt($total) }}</b></td></tr>
    </tbody>
</table>
<p class="muted" style="margin-top:20px">Certificates for each programme can be verified at {{ url('/verify') }}. Generated {{ now()->format('j F Y H:i') }}.</p>
<div class="foot">ACPM Training Hub · Association of Construction Project Managers · {{ setting('contact_email', 'admin@acpm.co.za') }}</div>
</body></html>
