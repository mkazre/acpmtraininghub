@php
    $e = $getRecord();
    $comps = \App\Models\Candidacy\Competency::whereIn('id', (array) $e->competency_ids)->ordered()->get();
    $actions = \App\Models\CandidateAction::whereIn('id', (array) $e->action_ids)->get();
@endphp
@include('filament.candidacy.styles')
<div class="cand">
    <h3 style="font-size:16px;font-weight:700;margin:0 0 8px">{{ $e->title }}</h3>
    <table>
        <tr><th style="width:30%">Type</th><td>{{ \App\Models\CandidateEvidence::KINDS[$e->kind] ?? $e->kind }} · {{ \App\Models\CandidateEvidence::STATUSES[$e->status] ?? $e->status }} · revision {{ $e->revision }} · with {{ $e->holder() }}</td></tr>
        @foreach(['project' => 'Project', 'employer' => 'Employer or host', 'role' => 'Role', 'stage_of_work' => 'Stage of work', 'registration_period' => 'Registration period', 'logbook_ref' => 'Logbook entry', 'supervisor_name' => 'Supervisor'] as $k => $l)
            @if($e->{$k})<tr><th>{{ $l }}</th><td>{{ $e->{$k} }}{{ $k === 'supervisor_name' && $e->supervisor_email ? ' · '.$e->supervisor_email : '' }}</td></tr>@endif
        @endforeach
        <tr><th>Dates</th><td>{{ $e->from_on?->format('j M Y') ?? '—' }}{{ $e->to_on ? ' – '.$e->to_on->format('j M Y') : '' }}@if($e->hours) · {{ $e->hours }} hours @endif</td></tr>
        @if($e->module)<tr><th>Module</th><td>{{ $e->module->label() }}</td></tr>@endif
        @if($e->session)<tr><th>Session</th><td>{{ $e->session->title }}</td></tr>@endif
        @if($e->course)<tr><th>Programme</th><td>{{ $e->course->title }}</td></tr>@endif
        <tr><th>{{ $e->kind === 'practical' ? 'What they personally did' : 'What they learned' }}</th><td style="white-space:pre-line">{{ $e->contribution }}</td></tr>
        @if($e->outcome)<tr><th>{{ $e->kind === 'practical' ? 'Decision or outcome' : 'Applied on a project' }}</th><td style="white-space:pre-line">{{ $e->outcome }}</td></tr>@endif
        <tr><th>Competency areas</th><td>{{ $comps->map->label()->implode('; ') ?: '—' }}</td></tr>
        @if($actions->isNotEmpty())<tr><th>Plan actions</th><td>{{ $actions->pluck('title')->implode('; ') }}</td></tr>@endif
        <tr><th>Files</th><td>@forelse((array) $e->files as $fid => $f)<a target="_blank" href="{{ route('candidacy.file', ['evidence', $e->id, $fid]) }}">{{ $f['name'] }}</a>@if(! empty($f['note'])) — {{ $f['note'] }}@endif<br>@empty — @endforelse</td></tr>
    </table>
    <h3 style="font-size:15px;font-weight:700;margin:16px 0 6px">Decisions</h3>
    <table>
        <thead><tr><th>Date</th><th>Revision</th><th>Who</th><th>Decision</th><th>Observed / reasons</th></tr></thead>
        <tbody>
            @forelse($e->reviews()->with('reviewer')->get() as $r)
                <tr><td>{{ $r->decided_on->format('j M Y') }}</td><td>{{ $r->revision }}</td><td>{{ $r->reviewer?->name }} ({{ $r->role }})</td><td>{{ \App\Models\CandidateReview::DECISIONS[$r->decision] ?? $r->decision }}</td><td>{{ trim($r->observed.' '.$r->reasons) ?: '—' }}</td></tr>
            @empty
                <tr><td colspan="5" class="muted">None yet.</td></tr>
            @endforelse
        </tbody>
    </table>
    <h3 style="font-size:15px;font-weight:700;margin:16px 0 6px">Revisions submitted</h3>
    <table>
        <thead><tr><th>Revision</th><th>Submitted</th><th>Note</th></tr></thead>
        <tbody>@foreach($e->revisions as $rev)<tr><td>{{ $rev->number }}</td><td>{{ $rev->submitted_at?->format('j M Y, H:i') }}</td><td>{{ $rev->note ?? '—' }}</td></tr>@endforeach</tbody>
    </table>
</div>
