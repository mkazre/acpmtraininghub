@php $s = $getRecord(); @endphp
@if($s->form)
    @include('forms.answers', ['form' => $s->form, 'data' => (array) $s->data, 'files' => (array) $s->files, 'submission' => $s])
    @if($s->staff_data)
        <h3 style="font-size:15px;font-weight:700;margin:18px 0 6px">Staff fields</h3>
        @include('forms.answers', ['form' => $s->form, 'data' => (array) $s->staff_data, 'audience' => 'staff'])
    @endif
@endif
