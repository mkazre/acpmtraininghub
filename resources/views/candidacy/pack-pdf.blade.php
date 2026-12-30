<!doctype html>
<html>
<head>
<meta charset="utf-8">
<style>
    @page { margin: 22mm 16mm 20mm; }
    body { font-family: DejaVu Sans, sans-serif; font-size: 10px; color: #1A2433; line-height: 1.45; }
    h1 { font-size: 20px; color: #012D6B; margin: 0 0 2px; }
    h2 { font-size: 14px; color: #012D6B; border-bottom: 2px solid #A29061; padding-bottom: 3px; margin: 18px 0 8px; page-break-after: avoid; }
    h3 { font-size: 11px; margin: 12px 0 4px; }
    table { width: 100%; border-collapse: collapse; margin-bottom: 8px; }
    th, td { border: 1px solid #DDE3EA; padding: 4px 6px; text-align: left; vertical-align: top; }
    th { background: #F4F6F9; font-weight: bold; }
    .muted { color: #6B7787; }
    .k { width: 32%; color: #4A5A6E; }
    .done { color: #17663A; font-weight: bold; }
    footer { position: fixed; bottom: -12mm; left: 0; right: 0; font-size: 8px; color: #6B7787; text-align: center; }
    .form-answers { font-size: 9.5px; }
</style>
</head>
<body>
<footer>{{ $c->reference }} · {{ $c->name }} · readiness pack generated {{ $generated->format('j M Y H:i') }} · confidential</footer>

<p class="muted" style="margin:0">ASSOCIATION OF CONSTRUCTION PROJECT MANAGERS · {{ \App\Services\Candidacy\CandidacyService::setting('programme_name', 'Structured Candidacy Programme') }}</p>
<h1>Candidate readiness pack</h1>
<p style="margin:0 0 10px"><strong>{{ $c->name }}</strong> · {{ $c->reference }} · {{ $c->user?->email }}</p>

<h2>Case summary</h2>
<table>
    <tr><td class="k">Cohort</td><td>{{ $c->cohort?->name ?? '—' }}</td><td class="k">Council rules version</td><td>{{ $c->rules_version ?? '—' }}</td></tr>
    <tr><td class="k">Stream</td><td>{{ $c->streamLabel() }}</td><td class="k">Council status</td><td>{{ $c->councilStatusLabel() }}</td></tr>
    <tr><td class="k">Council category / number</td><td>{{ trim(($c->council_category ?? '').' '.($c->registration_number ?? '')) ?: '—' }}</td><td class="k">Route</td><td>{{ $c->route?->title ?? '—' }}</td></tr>
    <tr><td class="k">ACPM stage</td><td>{{ $c->stage?->title ?? '—' }}</td><td class="k">Case status</td><td>{{ ucfirst($c->status) }}{{ $c->blocker ? ' · '.$c->blocker : '' }}</td></tr>
    <tr><td class="k">Mentor</td><td>{{ $c->mentor?->name ?? 'Not yet assigned' }}</td><td class="k">Workplace supervisor</td><td>{{ $c->supervisor?->name ?? 'Not yet assigned' }}</td></tr>
    <tr><td class="k">Employer</td><td>{{ $c->employer ?? '—' }}</td><td class="k">Coordinator</td><td>{{ $c->coordinator?->name ?? '—' }}</td></tr>
</table>
<table>
    <tr><th>Competency coverage (verified practice)</th><th>Learning areas completed</th><th>Practical hours (recorded / verified)</th><th>Logbook entries</th></tr>
    <tr>
        <td>{{ $summary['coverage']['verified'] }} of {{ $summary['coverage']['assigned'] ?: 'not yet set' }}</td>
        <td>{{ $summary['coverage']['learning'] }} of {{ $summary['coverage']['assigned'] ?: 'not yet set' }}</td>
        <td>{{ rtrim(rtrim(number_format($summary['hours']['recorded'], 2), '0'), '.') }} / {{ rtrim(rtrim(number_format($summary['hours']['verified'], 2), '0'), '.') }}</td>
        <td>{{ $summary['logbook'] }}</td>
    </tr>
</table>

<h3>Stages</h3>
<table>
    <tr><th>Stage</th><th>Status</th></tr>
    @foreach($timeline as $t)
        <tr><td>{{ $t['stage']->title }}</td><td class="{{ $t['done'] ? 'done' : '' }}">{{ $t['done'] ? 'Done' : ($t['current'] ? 'Current' : 'Not yet') }}</td></tr>
    @endforeach
</table>

@if($c->registration_periods)
    <h3>Registration periods (verified by ACPM)</h3>
    <table>
        <tr><th>From</th><th>To</th><th>Treatment</th><th>Council recognition</th></tr>
        @foreach($c->registration_periods as $p)
            <tr><td>{{ $p['from'] ?? '' }}</td><td>{{ $p['to'] ?? '' }}</td><td>{{ $p['treatment'] ?? '' }}</td><td>{{ $p['recognition'] ?? '' }}</td></tr>
        @endforeach
    </table>
@endif

<h2>Form versions</h2>
<table>
    <tr><th>Form</th><th>Received</th><th>Status</th><th>Reviewed</th></tr>
    @forelse($c->submissions as $s)
        <tr><td>{{ $s->candidacyForm?->label() ?? $s->form?->name }}</td><td>{{ $s->created_at->format('j M Y H:i') }}</td><td>{{ \App\Models\FormSubmission::STATUSES[$s->status] ?? $s->status }}</td><td>{{ $s->reviewed_at?->format('j M Y') }} {{ $s->review_note }}</td></tr>
    @empty
        <tr><td colspan="4" class="muted">None</td></tr>
    @endforelse
</table>

@if($c->intake && $c->intake->form)
    <h2>Intake form (latest version)</h2>
    @include('forms.answers', ['form' => $c->intake->form, 'data' => (array) $c->intake->data, 'files' => (array) $c->intake->files, 'pdf' => true])
    @if($c->intake->staff_data)
        <h3>ACPM review</h3>
        @include('forms.answers', ['form' => $c->intake->form, 'data' => (array) $c->intake->staff_data, 'audience' => 'staff', 'pdf' => true])
    @endif
@endif

<h2>Individual Development Plan versions</h2>
@forelse($c->idps as $idp)
    <h3>Version {{ $idp->version }} · {{ \App\Models\CandidateIdp::STATUSES[$idp->status] ?? $idp->status }}{{ $idp->agreed_at ? ' · agreed '.$idp->agreed_at->format('j M Y').' by '.($idp->agreedBy?->name ?? '') : '' }}{{ $idp->review_on ? ' · review '.$idp->review_on->format('j M Y') : '' }}</h3>
    @if($idp->goals)<p><strong>Goals:</strong> {!! nl2br(e($idp->goals)) !!}</p>@endif
    <table>
        <tr><th>Competency area</th><th>Applicable</th><th>Self</th><th>Mentor</th><th>Gap and notes</th></tr>
        @foreach((array) $idp->baseline as $cid => $row)
            <tr><td>{{ $competencies[$cid]?->label() ?? $cid }}</td><td>{{ ! empty($row['applicable']) ? 'Yes' : 'No' }}</td><td>{{ \App\Models\CandidateIdp::RATINGS[$row['self'] ?? ''] ?? '' }}</td><td>{{ \App\Models\CandidateIdp::RATINGS[$row['mentor'] ?? ''] ?? '' }}</td><td>{{ $row['gap'] ?? '' }}</td></tr>
        @endforeach
    </table>
    @if($idp->actions->isNotEmpty())
        <table>
            <tr><th>Action</th><th>Type</th><th>Owner</th><th>Due</th><th>Status</th></tr>
            @foreach($idp->actions as $a)
                <tr><td>{{ $a->title }}</td><td>{{ \App\Models\CandidateAction::KINDS[$a->kind] ?? $a->kind }}</td><td>{{ $a->ownerLabel() }}</td><td>{{ $a->due_on?->format('j M Y') }}{{ $a->due_source ? ' ('.$a->due_source.')' : '' }}</td><td>{{ ucfirst($a->status) }}</td></tr>
            @endforeach
        </table>
    @endif
@empty
    <p class="muted">No plan yet.</p>
@endforelse

<h2>Evidence index</h2>
<table>
    <tr><th>#</th><th>Item</th><th>Type</th><th>Dates</th><th>Hours</th><th>Competency areas</th><th>Status</th><th>Revision</th></tr>
    @forelse($c->evidence as $e)
        <tr>
            <td>{{ $e->id }}</td><td>{{ $e->title }}@if($e->project)<br><span class="muted">{{ $e->project }}{{ $e->employer ? ' · '.$e->employer : '' }}</span>@endif</td>
            <td>{{ \App\Models\CandidateEvidence::KINDS[$e->kind] ?? $e->kind }}</td>
            <td>{{ $e->from_on?->format('d/m/Y') }}{{ $e->to_on ? ' – '.$e->to_on->format('d/m/Y') : '' }}</td>
            <td>{{ $e->kind === 'practical' ? $e->hours : '' }}</td>
            <td>{{ collect((array) $e->competency_ids)->map(fn ($id) => $competencies[$id]?->label())->filter()->implode('; ') }}</td>
            <td>{{ \App\Models\CandidateEvidence::STATUSES[$e->status] ?? $e->status }}</td>
            <td>{{ $e->revision }}</td>
        </tr>
    @empty
        <tr><td colspan="8" class="muted">None</td></tr>
    @endforelse
</table>
@foreach($c->evidence as $e)
    @if($e->reviews->isNotEmpty() || $e->contribution)
        <h3>#{{ $e->id }} {{ $e->title }}</h3>
        @if($e->contribution)<p><strong>Contribution:</strong> {!! nl2br(e($e->contribution)) !!}</p>@endif
        @if($e->outcome)<p><strong>Decision or outcome:</strong> {!! nl2br(e($e->outcome)) !!}</p>@endif
        @if($e->logbook_ref)<p><strong>Logbook entry:</strong> {{ $e->logbook_ref }}</p>@endif
        @if($e->files)<p><strong>Files:</strong> {{ collect($e->files)->pluck('name')->implode(', ') }}</p>@endif
        @if($e->reviews->isNotEmpty())
            <table>
                <tr><th>Date</th><th>Revision</th><th>Reviewer</th><th>Decision</th><th>Observed / reasons</th></tr>
                @foreach($e->reviews as $r)
                    <tr><td>{{ $r->decided_on->format('j M Y') }}</td><td>{{ $r->revision }}</td><td>{{ $r->reviewer?->name }} ({{ $r->role }})</td><td>{{ \App\Models\CandidateReview::DECISIONS[$r->decision] ?? $r->decision }}</td><td>{{ trim($r->observed.' '.$r->reasons) }}</td></tr>
                @endforeach
            </table>
        @endif
    @endif
@endforeach

<h2>Readiness and Council records</h2>
<table>
    <tr><th>Date</th><th>Record</th><th>Decision</th><th>Source</th><th>Reference</th><th>Notes</th></tr>
    @forelse($c->councilRecords as $r)
        <tr><td>{{ $r->occurred_on->format('j M Y') }}</td><td>{{ \App\Models\CandidateCouncilRecord::KINDS[$r->kind] ?? $r->kind }}</td><td>{{ \App\Models\CandidateCouncilRecord::READINESS[$r->decision] ?? $r->decision }}</td><td>{{ $r->source }}</td><td>{{ $r->reference }}</td><td>{{ $r->notes }}</td></tr>
    @empty
        <tr><td colspan="6" class="muted">None yet</td></tr>
    @endforelse
</table>

<h2>Case history</h2>
<table>
    <tr><th style="width:16%">When</th><th style="width:20%">Who</th><th>What</th></tr>
    @foreach($events as $ev)
        <tr><td>{{ $ev->created_at?->format('j M Y H:i') }}</td><td>{{ $ev->user?->name ?? 'System' }} ({{ $ev->role }})</td><td>{{ $ev->title }}@if($ev->old_value !== null || $ev->new_value !== null) — from “{{ $ev->old_value ?? 'empty' }}” to “{{ $ev->new_value ?? 'empty' }}”@endif @if($ev->body)<br><span class="muted">{{ $ev->body }}</span>@endif</td></tr>
    @endforeach
</table>
</body>
</html>
