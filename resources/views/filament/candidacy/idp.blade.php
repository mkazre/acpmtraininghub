@php
    $i = $getRecord();
    $comps = \App\Models\Candidacy\Competency::ordered()->get()->keyBy('id');
    $ratings = \App\Models\CandidateIdp::RATINGS;
@endphp
@include('filament.candidacy.styles')
<div class="cand">
    <p class="muted" style="margin:0 0 10px">Version {{ $i->version }} · {{ \App\Models\CandidateIdp::STATUSES[$i->status] ?? $i->status }}@if($i->agreed_at) · agreed {{ $i->agreed_at->format('j M Y') }} by {{ $i->agreedBy?->name }}@endif @if($i->review_on) · review {{ $i->review_on->format('j M Y') }}@endif</p>
    <table>
        @foreach(['aspirations' => 'Registration and career aspirations', 'goals' => 'SMART goals and priorities', 'rotation' => 'Placement, rotation or sector moves', 'support_needed' => 'Support needed', 'mentor_note' => 'Mentor / ACPM comments'] as $k => $l)
            @if($i->{$k})<tr><th style="width:30%">{{ $l }}</th><td style="white-space:pre-line">{{ $i->{$k} }}</td></tr>@endif
        @endforeach
    </table>
    <h3 style="font-size:15px;font-weight:700;margin:16px 0 6px">Baseline</h3>
    <table>
        <thead><tr><th>Competency area</th><th>Applies</th><th>Self</th><th>Mentor</th><th>Gap</th></tr></thead>
        <tbody>
            @forelse((array) $i->baseline as $cid => $row)
                <tr><td>{{ $comps[$cid]?->label() ?? $cid }}</td><td>{{ ! empty($row['applicable']) ? 'Yes' : 'No' }}</td><td>{{ $ratings[$row['self'] ?? ''] ?? '—' }}</td><td>{{ $ratings[$row['mentor'] ?? ''] ?? '—' }}</td><td>{{ $row['gap'] ?? '' }}</td></tr>
            @empty
                <tr><td colspan="5" class="muted">Not filled in yet.</td></tr>
            @endforelse
        </tbody>
    </table>
</div>
