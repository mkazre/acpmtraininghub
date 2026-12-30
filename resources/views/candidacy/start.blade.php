@php $programme = \App\Services\Candidacy\CandidacyService::setting('programme_name', 'Structured Candidacy Programme'); @endphp
<x-layout.account :title="$programme" heading="My candidacy" :eyebrow="$programme">
    <section class="card p-8 flex flex-col gap-4 max-w-[820px]">
        <p class="eyebrow">Professional Registration Pathway</p>
        <h2 class="h-app !text-[26px] m-0">Construction Management (CM) and Construction Project Management (CPM)</h2>
        <p class="m-0 text-acpm-muted">Your candidacy starts with Form 01, the candidate intake and registration profile. ACPM verifies it and confirms your route. You then agree a development plan with your mentor, collect verified evidence, and prepare for your Council assessment, all from this page.</p>
        @if($intake && $intake->form && $intake->form->is_active)
            <div class="flex flex-wrap gap-3 items-center">
                <a href="{{ route('forms.show', $intake->form->slug) }}" class="btn btn-primary">{{ $draft ? 'Carry on with my intake form' : 'Start my intake form' }}</a>
                @if($draft)<span class="text-[14px] text-acpm-muted">Saved {{ $draft->updated_at->format('j M Y, H:i') }}</span>@endif
            </div>
        @else
            <div class="alert alert-info">The intake for the next cohort is not open yet. Please check back soon.</div>
        @endif
    </section>
</x-layout.account>
