<div class="font-body" x-data x-on:form-step.window="$el.scrollIntoView({ behavior: 'smooth', block: 'start' })">
    @if($finished)
        <div class="alert alert-success text-[16px]">{{ $finished }}</div>
    @elseif($refusal)
        <div class="card p-8 flex flex-col gap-4" role="alert">
            <h2 class="h-app m-0 text-[22px]">This form is not open to you</h2>
            <p class="m-0 text-acpm-ink whitespace-pre-line">{{ $refusal }}</p>
            <p class="m-0 text-acpm-muted text-[15px]">If you think this is a mistake, for example your membership was renewed recently, please contact ACPM and we will check your record.</p>
            <div class="flex flex-wrap gap-3">
                <a href="{{ route('contact') }}" class="btn btn-outline btn-md">Contact ACPM</a>
            </div>
        </div>
    @elseif($mustSignIn)
        <div class="card p-8 flex flex-col gap-4">
            <h2 class="h-app m-0 text-[22px]">Sign in to start this form</h2>
            @if($rule = trim((string) ($form->settings['eligibility']['message'] ?? '')))
                <p class="m-0 text-acpm-ink whitespace-pre-line"><strong>Who may send it:</strong> {{ $rule }}</p>
            @endif
            <p class="m-0 text-acpm-muted">Your answers and documents are saved to your ACPM Training Hub account, so you can finish later and follow your progress. New here? Creating an account is free and takes a minute. You come straight back to this form afterwards.</p>
            <div class="flex flex-wrap gap-3">
                <a href="{{ $this->signInUrl('register') }}" class="btn btn-primary btn-md">Create a free account</a>
                <a href="{{ $this->signInUrl('login') }}" class="btn btn-outline btn-md">I already have an account</a>
            </div>
        </div>
    @else
        @php $drafts = \App\Support\FormEngine::setting($form, 'drafts') && auth()->check(); @endphp
        @guest
            @if(\App\Support\FormEngine::setting($form, 'account') === 'required' && $this->makesAccounts($form))
                <div class="alert alert-info mb-6 text-[15px]">
                    <strong>Already have an ACPM Training Hub account?</strong> <a href="{{ $this->signInUrl('login') }}" class="link-strong">Sign in first</a> so your details are filled in and you can save and finish later.
                    New here? Just fill in the form: your free account is created when you send it.
                </div>
            @endif
        @endguest
        @if(count($steps) > 1)
            <div class="mb-8">
                <div class="flex justify-between items-baseline text-[14px] text-acpm-muted mb-2">
                    <span>Step {{ $step + 1 }} of {{ count($steps) }}</span>
                    @if($savedAt)<span>Saved {{ $savedAt }}</span>@endif
                </div>
                <div class="h-1.5 bg-acpm-line" aria-hidden="true"><div class="h-1.5 bg-acpm-navy transition-all" style="width: {{ round(($step + 1) / count($steps) * 100) }}%"></div></div>
                <ol class="flex flex-wrap gap-x-6 gap-y-2 text-[14px] font-semibold m-0 mt-4 p-0 list-none" aria-label="Steps">
                    @foreach($steps as $i => $s)
                        <li @if($i === $step) aria-current="step" @endif>
                            @if($i < $step)
                                <button type="button" wire:click="goTo({{ $i }})" class="text-acpm-success underline-offset-2 hover:underline">✓ {{ $s['title'] ?? 'Step '.($i + 1) }}</button>
                            @else
                                <span class="{{ $i === $step ? 'text-acpm-ink' : 'text-acpm-muted' }}">{{ $i + 1 }} {{ $s['title'] ?? 'Step '.($i + 1) }}</span>
                            @endif
                        </li>
                    @endforeach
                </ol>
            </div>
        @elseif($savedAt)
            <p class="m-0 mb-4 text-[14px] text-acpm-muted text-right">Saved {{ $savedAt }}</p>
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
            @if($errors->any() && ! $errors->has('form'))
                <div class="alert alert-error" role="alert">Please check the {{ $errors->count() === 1 ? 'answer' : $errors->count().' answers' }} marked above.</div>
            @endif

            <div class="flex flex-wrap justify-between items-center gap-3 pt-2">
                <div class="flex flex-wrap gap-3">
                    @if($step > 0)
                        <button type="button" wire:click="back" class="btn btn-outline">← Back</button>
                    @endif
                    @if($drafts)
                        <button type="button" wire:click="saveDraft" class="btn btn-outline" wire:loading.attr="disabled" wire:target="saveDraft">
                            <span wire:loading.remove wire:target="saveDraft">Save and finish later</span><span wire:loading wire:target="saveDraft">Saving…</span>
                        </button>
                    @endif
                </div>
                <button type="submit" class="btn btn-primary" wire:loading.attr="disabled">
                    {{ $step < count($steps) - 1 ? 'Next →' : ($form->submit_label ?: 'Submit') }}
                </button>
            </div>
            @if($drafts)
                <p class="m-0 text-[13px] text-acpm-muted">Your answers are saved each time you go to the next step. You can close this page and carry on later from the same link.</p>
            @endif
        </form>
    @endif
</div>
