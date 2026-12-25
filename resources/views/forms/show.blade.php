<x-layout.app :title="$form->name" noindex>
    @php $intro = \App\Support\FormEngine::setting($form, 'intro'); $course = $for !== '' ? \App\Models\Course::where('slug', $for)->first() : null; @endphp
    <section class="bg-acpm-surface border-b border-acpm-line">
        <div class="container-site pt-12 pb-10 flex flex-col gap-3 max-w-[900px]">
            <h1 class="h-page">{{ $form->name }}</h1>
            @if($course)<p class="m-0 text-acpm-muted text-[16px]">Before you take up <strong class="text-acpm-ink">{{ $course->title }}</strong>.</p>@endif
            @if($intro)<div class="prose-acpm text-[16px] text-acpm-muted">{!! nl2br(e($intro)) !!}</div>@endif
        </div>
    </section>
    <div class="container-site pt-10 pb-24 max-w-[900px]">
        <livewire:form-wizard :form="$form" :for="$for" />
    </div>
</x-layout.app>
