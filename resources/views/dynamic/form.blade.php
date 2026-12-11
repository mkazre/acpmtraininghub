@php $form = \App\Models\FormDefinition::where('slug', $attrs['form'] ?? 'contact')->where('is_active', true)->first(); @endphp
@if($form)
    <x-form-renderer :form="$form" />
@endif
