<x-filament-panels::page>
    @include('filament.candidacy.styles')
    @php $view = fn ($c) => \App\Filament\Candidacy\Resources\Candidates\CandidateResource::getUrl('view', ['record' => $c]); @endphp
    <div class="cand" style="display:flex;flex-direction:column;gap:22px">
        <div style="display:flex;gap:10px;align-items:center;flex-wrap:wrap">
            <label for="cohort" style="font-weight:600">Cohort</label>
            <select id="cohort" wire:model.live="cohort" style="border:1px solid #C9D2DE;padding:6px 10px;min-width:220px">
                <option value="">All cohorts</option>
                @foreach($cohorts as $id => $name)<option value="{{ $id }}">{{ $name }}</option>@endforeach
            </select>
            <span class="muted">{{ $total }} open {{ \Illuminate\Support\Str::plural('case', $total) }}</span>
        </div>

        <div class="cand-grid">
            @foreach($queues as $q)
                <a href="{{ $q['url'] }}" class="cand-tile" style="text-decoration:none;color:inherit;{{ $q['count'] ? 'border-left:4px solid #A29061' : '' }}">
                    <p class="k">{{ $q['label'] }}</p><p class="v">{{ $q['count'] }}</p>
                </a>
            @endforeach
        </div>

        <section class="cand-tile">
            <h2 style="font-size:16px;font-weight:700;margin:0 0 10px">Candidates by stage and stream</h2>
            <table>
                <thead><tr><th>Stage</th>@foreach($streams as $label)<th>{{ $label }}</th>@endforeach<th>Total</th></tr></thead>
                <tbody>
                    @foreach($stages as $stage)
                        @php $rowTotal = array_sum($matrix[$stage->id]); @endphp
                        <tr>
                            <td><strong>{{ $stage->title }}</strong></td>
                            @foreach($streams as $key => $label)
                                <td>@if($matrix[$stage->id][$key])<a href="{{ $this->link(['stage_id' => $stage->id, 'stream' => $key]) }}">{{ $matrix[$stage->id][$key] }}</a>@else<span class="muted">0</span>@endif</td>
                            @endforeach
                            <td>@if($rowTotal)<a href="{{ $this->link(['stage_id' => $stage->id]) }}"><strong>{{ $rowTotal }}</strong></a>@else<span class="muted">0</span>@endif</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </section>

        @foreach([
            ['Overdue actions', $overdue, fn ($a) => [$a->title, $a->candidate, $a->ownerLabel(), (int) $a->due_on->diffInDays(today()).' days overdue']],
            ['Evidence awaiting review', $awaiting, fn ($e) => [$e->title.' (revision '.$e->revision.')', $e->candidate, $e->holder(), ($e->submitted_at ? (int) $e->submitted_at->diffInDays(now()) : 0).' days outstanding']],
            ['Plans awaiting agreement', $idps, fn ($i) => ['Development plan version '.$i->version, $i->candidate, $i->candidate->mentor?->name ?? 'ACPM', ($i->submitted_at ? (int) $i->submitted_at->diffInDays(now()) : 0).' days outstanding']],
            ['Returned to candidates', $returned, fn ($a) => [$a->title, $a->candidate, 'Candidate', (int) $a->created_at->diffInDays(now()).' days outstanding']],
            ['Actions without a person', $unassigned, fn ($a) => [$a->title, $a->candidate, \App\Models\CandidateAction::OWNERS[$a->owner_role] ?? $a->owner_role, (int) $a->created_at->diffInDays(now()).' days outstanding']],
        ] as [$heading, $rows, $map])
            <section class="cand-tile">
                <h2 style="font-size:16px;font-weight:700;margin:0 0 10px">{{ $heading }} <span class="muted" style="font-weight:400">({{ $rows->count() }}{{ $rows->count() === 25 ? '+' : '' }})</span></h2>
                @if($rows->isEmpty())
                    <p class="muted" style="margin:0">None.</p>
                @else
                    <table>
                        <thead><tr><th>Item</th><th>Candidate</th><th>With</th><th>Outstanding</th></tr></thead>
                        <tbody>
                            @foreach($rows as $row)
                                @php [$item, $cand, $who, $days] = $map($row); @endphp
                                <tr><td>{{ $item }}</td><td><a href="{{ $view($cand) }}">{{ $cand->name }}</a> <span class="muted">{{ $cand->reference }}</span></td><td>{{ $who }}</td><td>{{ $days }}</td></tr>
                            @endforeach
                        </tbody>
                    </table>
                @endif
            </section>
        @endforeach

        <section class="cand-tile">
            <h2 style="font-size:16px;font-weight:700;margin:0 0 10px">Review dates in the next 14 days or passed</h2>
            @forelse($reviews as $c)
                <p style="margin:0 0 6px"><a href="{{ $view($c) }}">{{ $c->name }}</a> <span class="muted">{{ $c->reference }}</span> · {{ $c->next_review_on->format('j M Y') }}{{ $c->next_review_on->isPast() ? ' (passed)' : '' }}</p>
            @empty
                <p class="muted" style="margin:0">None.</p>
            @endforelse
        </section>
    </div>
</x-filament-panels::page>
