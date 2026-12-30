@php $c = $getRecord(); $s = $c->intake; @endphp
@include('filament.candidacy.styles')
<div class="cand">
    @if(! $s || ! $s->form)
        <p class="muted" style="margin:0">No intake form yet.</p>
    @else
        <p class="muted" style="margin:0 0 10px">Version received {{ $s->created_at->format('j M Y, H:i') }} · {{ $c->submissions()->where('candidacy_form_id', $s->candidacy_form_id)->count() }} version(s) in total · status: {{ \App\Models\FormSubmission::STATUSES[$s->status] ?? $s->status }}</p>
        @include('forms.answers', ['form' => $s->form, 'data' => (array) $s->data, 'files' => (array) $s->files, 'submission' => $s])
        @if($s->staff_data)
            <h3 style="font-size:15px;font-weight:700;margin:18px 0 6px">ACPM review</h3>
            @include('forms.answers', ['form' => $s->form, 'data' => (array) $s->staff_data, 'audience' => 'staff'])
        @endif
    @endif
</div>
