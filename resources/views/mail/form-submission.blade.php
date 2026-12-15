<x-mail::message :no-reply="false">
# New {{ $submission->form->name }} submission

<x-mail::table>
| Field | Value |
|:--|:--|
@foreach($submission->data as $key => $value)
| {{ ucfirst(str_replace('_', ' ', $key)) }} | {{ is_bool($value) ? ($value ? 'Yes' : 'No') : str_replace(["\r", "\n", '|'], [' ', ' ', '/'], (string) $value) }} |
@endforeach
</x-mail::table>

Submitted {{ $submission->created_at->format('j M Y H:i') }}.

<x-mail::button :url="url('/admin/form-submissions')">View in admin</x-mail::button>
</x-mail::message>
