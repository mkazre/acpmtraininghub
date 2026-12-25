@php $form = \App\Models\FormDefinition::where('slug', $attrs['form'] ?? 'contact')->where('is_active', true)->first(); @endphp
@if($form && \App\Support\FormEngine::isAdvanced($form))
    <livewire:form-wizard :form="$form" />
@elseif($form)
    <x-form-renderer :form="$form" />
@endif
