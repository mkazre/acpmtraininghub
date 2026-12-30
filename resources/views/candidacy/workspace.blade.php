@php $decisions = \App\Models\CandidateReview::DECISIONS; $statuses = \App\Models\CandidateEvidence::STATUSES; @endphp
<x-layout.account title="Candidacy workspace" heading="Candidacy workspace" :eyebrow="\App\Services\Candidacy\CandidacyService::setting('programme_name', 'Structured Candidacy Programme')">
    <div class="grid gap-5 lg:grid-cols-2">
        <section class="card p-7">
            <h2 class="h-app !text-[20px] m-0 mb-1">Waiting for your decision</h2>
            <p class="m-0 mb-4 text-[14px] text-acpm-muted">Work items to verify or review, oldest first.</p>
            @forelse($evidence as $e)
                <a href="{{ route('candidacy.case', $e->candidate) }}?tab={{ $e->kind === 'practical' ? 'evidence' : 'learning' }}" class="flex justify-between gap-3 py-3 border-b border-acpm-line last:border-0 no-underline text-acpm-ink hover:bg-acpm-surface px-2 -mx-2">
                    <span><strong>{{ $e->title }}</strong><span class="block text-[14px] text-acpm-muted">{{ $e->candidate->name }} · {{ $statuses[$e->status] }} · revision {{ $e->revision }}</span></span>
                    <span class="text-[14px] text-acpm-muted whitespace-nowrap">{{ $e->submitted_at?->diffForHumans() }}</span>
                </a>
            @empty
                <p class="m-0 text-acpm-muted">Nothing is waiting for you.</p>
            @endforelse
        </section>
        <section class="card p-7">
            <h2 class="h-app !text-[20px] m-0 mb-1">Your open actions</h2>
            <p class="m-0 mb-4 text-[14px] text-acpm-muted">Actions on your candidates' plans that you own.</p>
            @forelse($actions as $a)
                <a href="{{ route('candidacy.case', $a->candidate) }}?tab=plan" class="flex justify-between gap-3 py-3 border-b border-acpm-line last:border-0 no-underline text-acpm-ink hover:bg-acpm-surface px-2 -mx-2">
                    <span><strong>{{ $a->title }}</strong><span class="block text-[14px] text-acpm-muted">{{ $a->candidate->name }}</span></span>
                    <span class="text-[14px] whitespace-nowrap {{ $a->isOverdue() ? 'text-acpm-danger font-semibold' : 'text-acpm-muted' }}">{{ $a->due_on?->format('j M Y') ?? 'No date' }}</span>
                </a>
            @empty
                <p class="m-0 text-acpm-muted">None.</p>
            @endforelse
        </section>
    </div>
    <section class="card p-7">
        <h2 class="h-app !text-[20px] m-0 mb-4">Your candidates</h2>
        <div class="overflow-x-auto">
            <table class="table-acpm min-w-[640px]">
                <thead><tr><th>Candidate</th><th>Your role</th><th>Stage</th><th>Cohort</th><th>Last activity</th></tr></thead>
                <tbody>
                    @forelse($cases as $c)
                        <tr>
                            <td><a href="{{ route('candidacy.case', $c) }}" class="link-strong">{{ $c->name }}</a><span class="block text-[13px] text-acpm-muted">{{ $c->reference }}</span></td>
                            <td>{{ $c->mentor_id === auth()->id() ? 'Mentor' : 'Workplace supervisor' }}</td>
                            <td>{{ $c->stage?->label() ?? '—' }}</td>
                            <td>{{ $c->cohort?->name ?? '—' }}</td>
                            <td>{{ $c->last_activity_at?->diffForHumans() ?? '—' }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="5" class="text-acpm-muted">No candidates are assigned to you yet.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </section>
</x-layout.account>
