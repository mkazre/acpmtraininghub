<x-mail::message :no-reply="false">
# New {{ $submission->form->name }} submission

<x-mail::table>
| Field | Value |
|:--|:--|
@foreach(\App\Support\FormEngine::readable($submission->form, (array) $submission->data, (array) $submission->files) as $label => $value)
| {{ str_replace('|', '/', $label) }} | {{ str_replace(["\r", "\n", '|'], [' ', ' ', '/'], $value) }} |
@endforeach
</x-mail::table>

Submitted {{ $submission->created_at->format('j M Y H:i') }}.

<x-mail::button :url="url('/admin/form-submissions')">View in admin</x-mail::button>
</x-mail::message>
