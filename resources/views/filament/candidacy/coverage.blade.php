@php
    $c = $getRecord();
    $cov = app(\App\Services\Candidacy\Progress::class)->coverage($c);
@endphp
@include('filament.candidacy.styles')
<div class="cand">
    @if(! $cov['assigned'])
        <p class="muted" style="margin:0">No competency areas are assigned yet: they are set by the agreed development plan.</p>
    @else
        <table>
            <thead><tr><th>Competency area</th><th>Practice submitted</th><th>Practice verified</th><th>Learning recorded</th><th>Learning reviewed</th><th>Evidence</th></tr></thead>
            <tbody>
                @foreach($cov['rows'] as $r)
                    <tr>
                        <td><strong>{{ $r['competency']->label() }}</strong></td>
                        <td>{{ $r['practice_submitted'] }}</td>
                        <td class="{{ $r['practice_verified'] ? 'ok' : '' }}">{{ $r['practice_verified'] ?: '—' }}</td>
                        <td>{{ $r['learning_submitted'] }}</td>
                        <td>{{ $r['learning_done'] ?: '—' }}</td>
                        <td>{{ $r['evidence']->map(fn ($e) => '#'.$e->id.' '.\Illuminate\Support\Str::limit($e->title, 40).' ('.(\App\Models\CandidateEvidence::STATUSES[$e->status] ?? $e->status).')')->implode('; ') ?: '—' }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
        <p class="muted" style="margin:8px 0 0">Coverage: {{ $cov['verified'] }} verified of {{ $cov['assigned'] }} assigned areas. Learning and verified practice are counted separately.</p>
    @endif
</div>
