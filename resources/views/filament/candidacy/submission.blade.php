@php $s = $getRecord(); @endphp
@include('filament.candidacy.styles')
<div class="cand">
    <p class="muted" style="margin:0 0 10px">{{ $s->candidacyForm?->label() ?? $s->form?->name }} · received {{ $s->created_at->format('j M Y, H:i') }} · {{ \App\Models\FormSubmission::STATUSES[$s->status] ?? $s->status }}</p>
    @if($s->form)
        @include('forms.answers', ['form' => $s->form, 'data' => (array) $s->data, 'files' => (array) $s->files, 'submission' => $s])
        @if($s->staff_data)
            <h3 style="font-size:15px;font-weight:700;margin:18px 0 6px">ACPM review</h3>
            @include('forms.answers', ['form' => $s->form, 'data' => (array) $s->staff_data, 'audience' => 'staff'])
        @endif
    @endif
    @if($s->review_note)<p style="margin-top:12px"><strong>Review note:</strong> {{ $s->review_note }}</p>@endif
</div>
