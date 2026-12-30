@php
    /** @var \App\Models\Candidate $c */
    $c = $getRecord();
    $p = app(\App\Services\Candidacy\Progress::class);
    $timeline = $p->timeline($c);
    $s = $p->summary($c);
    $cov = $s['coverage'];
    $next = $s['next'];
    $fmt = fn ($n) => rtrim(rtrim(number_format((float) $n, 2), '0'), '.');
@endphp
@include('filament.candidacy.styles')
<div class="cand">
    <div class="cand-stages" style="grid-template-columns: repeat({{ max(1, count($timeline)) }}, minmax(0, 1fr))">
        @foreach($timeline as $t)
            <div class="{{ $t['current'] ? 'cur' : ($t['done'] ? 'done' : '') }}" title="{{ $t['stage']->staff_guidance }}"><strong>{{ $t['done'] && ! $t['current'] ? '✓ ' : '' }}{{ $t['stage']->label() }}</strong><br>{{ $t['current'] ? 'Current' : ($t['done'] ? 'Done' : '') }}</div>
        @endforeach
    </div>
    <div class="cand-next {{ $next?->isOverdue() ? 'over' : '' }}">
        <p class="muted" style="margin:0;font-size:12px">NEXT ACTION</p>
        @if($next)
            <p style="margin:2px 0 0;font-size:16px;font-weight:700">{{ $next->title }}</p>
            <p class="muted" style="margin:2px 0 0">Owner: <strong>{{ $next->ownerLabel() }}</strong>@if($next->due_on) · due {{ $next->due_on->format('j M Y') }} ({{ $next->due_on->isPast() ? (int) $next->due_on->diffInDays(today()).' days overdue' : 'in '.today()->diffInDays($next->due_on).' days' }})@endif @if($next->due_source) · source: {{ $next->due_source }}@endif</p>
        @else
            <p style="margin:2px 0 0">Nothing open.</p>
        @endif
        @if($c->blocker)<p style="margin:6px 0 0;color:#A4262C;font-weight:600">Blocker: {{ $c->blocker }}</p>@endif
    </div>
    <div class="cand-grid">
        <div class="cand-tile"><p class="k">Competency coverage (verified practice)</p><p class="v">{{ $cov['assigned'] ? $cov['verified'].' / '.$cov['assigned'] : 'Not yet set' }}</p>@if($cov['assigned'])<div class="bar"><span style="width:{{ $cov['percent'] }}%"></span></div><p class="s">{{ $cov['submitted'] }} areas with practical evidence submitted</p>@endif</div>
        <div class="cand-tile"><p class="k">Learning</p><p class="v">{{ $s['learning']['done'] }} / {{ $s['learning']['recorded'] }}</p><p class="s">reviewed / recorded · {{ $cov['learning'] }} areas covered</p></div>
        <div class="cand-tile"><p class="k">Practical hours</p><p class="v">{{ $fmt($s['hours']['verified']) }} / {{ $fmt($s['hours']['recorded']) }}</p><p class="s">verified / recorded, each activity once</p></div>
        <div class="cand-tile"><p class="k">Logbook-linked entries</p><p class="v">{{ $s['logbook'] }}</p></div>
        <div class="cand-tile"><p class="k">Council status</p><p class="v" style="font-size:15px">{{ $c->councilStatusLabel() }}</p><p class="s">{{ $c->route?->title }}{{ $c->outcome ? ' · Outcome: '.$c->outcome : '' }}</p></div>
        <div class="cand-tile"><p class="k">Stream</p><p class="v" style="font-size:15px">{{ $c->streamLabel() }}</p><p class="s">Rules: {{ $c->rules_version ?? '—' }}</p></div>
    </div>
    <table style="margin-top:14px">
        <thead><tr><th>Track</th><th>Sessions attended</th><th>Actions done</th><th>Learning reviewed</th></tr></thead>
        <tbody>
            @foreach($s['tracks'] as $t)
                <tr><td>{{ $t['track']->label() }}</td><td>{{ $t['track']->has_sessions ? $t['sessions_attended'].' of '.$t['sessions_assigned'] : '—' }}</td><td>{{ $t['actions_done'] }} of {{ $t['actions_done'] + $t['actions_open'] }}</td><td>{{ $t['evidence_done'] }} of {{ $t['evidence'] }}</td></tr>
            @endforeach
        </tbody>
    </table>
</div>
