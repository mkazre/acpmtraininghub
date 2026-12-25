<div class="font-body" x-data x-on:form-step.window="$el.scrollIntoView({ behavior: 'smooth', block: 'start' })">
    @if($finished)
        <div class="alert alert-success text-[16px]">{{ $finished }}</div>
    @else
        @if(count($steps) > 1)
            <ol class="flex flex-wrap gap-x-6 gap-y-2 text-[14px] font-semibold m-0 mb-8 p-0 list-none" aria-label="Steps">
                @foreach($steps as $i => $s)
                    <li class="{{ $i < $step ? 'text-acpm-success' : ($i === $step ? 'text-acpm-ink' : 'text-acpm-muted') }}" @if($i === $step) aria-current="step" @endif>
                        {{ $i < $step ? '✓' : $i + 1 }} {{ $s['title'] ?? 'Step '.($i + 1) }}
                    </li>
                @endforeach
            </ol>
        @endif

        <form wire:submit="{{ $step < count($steps) - 1 ? 'next' : 'submit' }}" class="card p-8 flex flex-col gap-6" novalidate>
            @if($current['title'] && count($steps) > 1)
                <div>
                    <h2 class="h-app !text-[24px] m-0">{{ $current['title'] }}</h2>
                    @if($current['description'])<p class="m-0 mt-2 text-acpm-muted">{!! nl2br(e($current['description'])) !!}</p>@endif
                </div>
            @endif

            <div class="grid sm:grid-cols-2 gap-x-5 gap-y-5">
                @foreach($current['items'] as $item)
                    @if(\App\Support\FormEngine::visible($item, $answers))
                        @include('livewire.partials.form-item', ['item' => $item, 'model' => 'answers.'.($item['name'] ?? ''), 'value' => $answers[$item['name'] ?? ''] ?? null, 'row' => null])
                    @endif
                @endforeach
            </div>

            @error('form')<div class="alert alert-error">{{ $message }}</div>@enderror

            <div class="flex flex-wrap justify-between gap-3 pt-2">
                @if($step > 0)
                    <button type="button" wire:click="back" class="btn btn-outline">← Back</button>
                @else
                    <span></span>
                @endif
                <button type="submit" class="btn btn-primary" wire:loading.attr="disabled">
                    {{ $step < count($steps) - 1 ? 'Next →' : ($form->submit_label ?: 'Submit') }}
                </button>
            </div>
        </form>
    @endif
</div>
