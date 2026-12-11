<div class="flex flex-col gap-6" data-protect>
    @if($view === 'intro')
        @if($quiz->description)<div class="prose-acpm">{!! $quiz->description !!}</div>@endif
        <div class="grid gap-4" style="grid-template-columns: repeat(auto-fit, minmax(150px, 1fr))">
            @foreach(array_filter([
                ['Questions', $questionCount],
                ['Pass mark', $quiz->pass_percent.'%'],
                ['Time limit', $quiz->time_limit_seconds ? round($quiz->time_limit_seconds / 60).' min' : 'None'],
                ['Attempts', $quiz->max_attempts ? max(0, $quiz->max_attempts - $history->count()).' of '.$quiz->max_attempts.' left' : 'Unlimited'],
            ]) as [$label, $value])
                <div class="card p-5"><p class="m-0 text-[13px] text-acpm-muted">{{ $label }}</p><p class="m-0 font-heading text-[26px] font-semibold">{{ $value }}</p></div>
            @endforeach
        </div>

        @if($passedBefore)
            <div class="alert alert-success">You have passed this quiz. You can retake it to improve your score{{ $quiz->max_attempts ? ' if attempts remain' : '' }}.</div>
        @endif

        @if(! $enrolled)
            <div class="alert alert-info">Enrol in the programme to take this assessment.</div>
        @elseif($blocked)
            <div class="alert alert-warn">{{ $blocked }}</div>
        @else
            <div><button type="button" wire:click="start" class="btn btn-primary">{{ $history->isEmpty() ? 'Start quiz' : 'Retake quiz' }}</button></div>
        @endif

        @if($history->isNotEmpty())
            <div class="flex flex-col gap-3">
                <p class="eyebrow">Your attempts</p>
                <div class="overflow-x-auto border border-acpm-line">
                    <table class="table-acpm min-w-[480px]">
                        <thead><tr><th>Date</th><th>Score</th><th>Result</th></tr></thead>
                        <tbody>
                            @foreach($history as $h)
                                <tr>
                                    <td class="text-acpm-muted">{{ $h->submitted_at->format('j M Y H:i') }}</td>
                                    <td class="font-semibold">{{ rtrim(rtrim(number_format($h->percent, 1), '0'), '.') }}%</td>
                                    <td>
                                        @if($h->status === 'pending_review')<span class="chip chip-warn">Awaiting marking</span>
                                        @elseif($h->passed)<span class="chip chip-success">Passed</span>
                                        @else<span class="chip chip-danger">Not passed</span>@endif
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </div>
        @endif

    @elseif($view === 'taking' && $attempt)
        @php $q = $questions[$current] ?? null; $total = $questions->count(); $remaining = $attempt->secondsRemaining(); @endphp
        <div class="flex flex-wrap items-center justify-between gap-4 p-4 bg-acpm-surface border border-acpm-line sticky top-[76px] z-20">
            <div class="flex items-center gap-3 text-[14px] text-acpm-muted flex-1 min-w-[200px]">
                <span class="whitespace-nowrap">Question <strong class="text-acpm-ink">{{ $current + 1 }}</strong> of {{ $total }}</span>
                <span class="progress flex-1 max-w-[260px]"><span style="width: {{ $total ? round(count(array_filter($answers, fn ($a) => $a !== null && $a !== '' && $a !== [])) / $total * 100) : 0 }}%"></span></span>
            </div>
            @if($remaining !== null)
                <div x-data="{ left: {{ $remaining }} }" x-init="const t = setInterval(() => { left--; if (left <= 0) { clearInterval(t); $wire.submit(); } }, 1000)"
                     class="font-heading font-semibold text-[20px] tabular-nums" :class="left < 60 ? 'text-acpm-danger' : 'text-acpm-ink'" aria-live="polite">
                    ⏱ <span x-text="Math.floor(left/60) + ':' + String(left%60).padStart(2,'0')"></span>
                </div>
            @endif
        </div>

        @if($q)
            <fieldset class="flex flex-col gap-5" wire:key="q{{ $q->id }}">
                <legend class="font-heading text-[24px] font-semibold leading-snug mb-4">
                    @if($q->type === 'fill_blank'){{ \Illuminate\Support\Str::of(strip_tags($q->prompt))->replace('{blank}', '_____') }}@else{!! strip_tags($q->prompt, '<strong><em><br><a><code>') !!}@endif
                </legend>
                <p class="m-0 -mt-3 text-[13px] text-acpm-muted">{{ \App\Models\Question::TYPES[$q->type] ?? '' }} · {{ rtrim(rtrim(number_format($q->points, 2), '0'), '.') }} {{ $q->points == 1 ? 'point' : 'points' }}@if($q->type === 'multiple') · select all that apply @endif</p>

                @switch($q->type)
                    @case('single') @case('true_false')
                        @foreach($order[$q->id] ?? [] as $aid)
                            @php $a = $q->answers->firstWhere('id', $aid); @endphp
                            <label class="flex items-center gap-4 p-4 border cursor-pointer transition-colors {{ (string) ($answers[$q->id] ?? '') === (string) $aid ? 'border-acpm-navy bg-[#EEF3FA]' : 'border-acpm-line hover:border-acpm-line-strong' }}">
                                <input type="radio" wire:model.live="answers.{{ $q->id }}" value="{{ $aid }}" class="check"> <span>{{ $a?->text }}</span>
                            </label>
                        @endforeach
                        @break
                    @case('multiple')
                        @foreach($order[$q->id] ?? [] as $aid)
                            @php $a = $q->answers->firstWhere('id', $aid); $sel = in_array((string) $aid, array_map('strval', (array) ($answers[$q->id] ?? []))); @endphp
                            <label class="flex items-center gap-4 p-4 border cursor-pointer {{ $sel ? 'border-acpm-navy bg-[#EEF3FA]' : 'border-acpm-line hover:border-acpm-line-strong' }}">
                                <input type="checkbox" wire:model.live="answers.{{ $q->id }}" value="{{ $aid }}" class="check"> <span>{{ $a?->text }}</span>
                            </label>
                        @endforeach
                        @break
                    @case('free_text')
                        <input type="text" wire:model.blur="answers.{{ $q->id }}" class="field" placeholder="Type your answer">
                        @break
                    @case('fill_blank')
                        @php $blanks = max(1, substr_count($q->prompt, '{blank}')); @endphp
                        <div class="grid gap-3 sm:grid-cols-2">
                            @for($i = 0; $i < $blanks; $i++)
                                <label><span class="field-label">Blank {{ $i + 1 }}</span><input type="text" wire:model.blur="answers.{{ $q->id }}.{{ $i }}" class="field"></label>
                            @endfor
                        </div>
                        @break
                    @case('sorting')
                        <p class="m-0 text-[14px] text-acpm-muted">Put these in the correct order using the arrows.</p>
                        <ol class="m-0 p-0 list-none flex flex-col gap-2">
                            @foreach($answers[$q->id] ?? [] as $i => $aid)
                                <li class="flex items-center gap-3 p-3 pl-4 border border-acpm-line bg-white" wire:key="s{{ $q->id }}-{{ $aid }}">
                                    <span class="w-7 h-7 bg-acpm-surface font-semibold text-[13px] flex items-center justify-center">{{ $i + 1 }}</span>
                                    <span class="flex-1">{{ $q->answers->firstWhere('id', $aid)?->text }}</span>
                                    <button type="button" wire:click="moveSort({{ $q->id }}, {{ $i }}, -1)" class="w-9 h-9 border border-acpm-line hover:border-acpm-ink disabled:opacity-30" @disabled($i === 0) aria-label="Move up">↑</button>
                                    <button type="button" wire:click="moveSort({{ $q->id }}, {{ $i }}, 1)" class="w-9 h-9 border border-acpm-line hover:border-acpm-ink disabled:opacity-30" @disabled($loop->last) aria-label="Move down">↓</button>
                                </li>
                            @endforeach
                        </ol>
                        @break
                    @case('matching')
                        <div class="flex flex-col gap-3">
                            @foreach($q->answers as $a)
                                <div class="grid sm:grid-cols-2 gap-3 items-center p-3 border border-acpm-line">
                                    <span class="font-semibold">{{ $a->text }}</span>
                                    <select wire:model.live="answers.{{ $q->id }}.{{ $a->id }}" class="field !min-h-[44px]">
                                        <option value="">Choose a match…</option>
                                        @foreach($order[$q->id] ?? [] as $key)<option value="{{ $key }}">{{ $key }}</option>@endforeach
                                    </select>
                                </div>
                            @endforeach
                        </div>
                        @break
                    @case('essay')
                        <textarea wire:model.blur="answers.{{ $q->id }}" class="field !min-h-[220px]" placeholder="Write your answer. A facilitator will mark this question."></textarea>
                        @break
                @endswitch
            </fieldset>
        @endif

        <div class="flex flex-wrap items-center justify-between gap-3 pt-4 border-t border-acpm-line">
            <button type="button" wire:click="go({{ $current - 1 }})" class="btn btn-outline btn-md" @disabled($current === 0)>← Previous</button>
            <div class="hidden md:flex flex-wrap gap-1.5 justify-center">
                @foreach($questions as $i => $qq)
                    @php $ans = $answers[$qq->id] ?? null; $done = $ans !== null && $ans !== '' && $ans !== []; @endphp
                    <button type="button" wire:click="go({{ $i }})" class="w-9 h-9 text-[13px] font-semibold border {{ $i === $current ? 'bg-acpm-navy text-white border-acpm-navy' : ($done ? 'bg-acpm-success-tint border-[#A7D7B8] text-acpm-success' : 'border-acpm-line text-acpm-ink') }}" aria-label="Question {{ $i + 1 }}">{{ $i + 1 }}</button>
                @endforeach
            </div>
            @if($current < $total - 1)
                <button type="button" wire:click="go({{ $current + 1 }})" class="btn btn-primary btn-md">Next →</button>
            @else
                <button type="button" wire:click="submit" wire:confirm="Submit your answers? You cannot change them afterwards." class="btn btn-gold btn-md">Submit quiz</button>
            @endif
        </div>

    @elseif($view === 'result' && $attempt)
        @php $attempt->refresh(); @endphp
        <div class="p-8 border {{ $attempt->status === 'pending_review' ? 'border-[#EBD9A0] bg-acpm-warn-tint' : ($attempt->passed ? 'border-[#A7D7B8] bg-acpm-success-tint' : 'border-[#F0C2C4] bg-acpm-danger-tint') }} flex flex-wrap items-center gap-8">
            <div class="relative w-[120px] h-[120px] shrink-0">
                <svg viewBox="0 0 36 36" class="w-full h-full -rotate-90" aria-hidden="true">
                    <circle cx="18" cy="18" r="15.9" fill="none" stroke="rgba(0,0,0,.08)" stroke-width="3"/>
                    <circle cx="18" cy="18" r="15.9" fill="none" stroke="{{ $attempt->passed ? '#17663A' : ($attempt->status === 'pending_review' ? '#A29061' : '#A4262C') }}" stroke-width="3" stroke-dasharray="{{ round($attempt->percent) }} 100"/>
                </svg>
                <span class="absolute inset-0 flex items-center justify-center font-heading font-semibold text-[26px]">{{ round($attempt->percent) }}%</span>
            </div>
            <div class="flex-1 min-w-[220px] flex flex-col gap-2">
                <p class="m-0 font-heading text-[30px] font-semibold leading-tight">
                    @if($attempt->status === 'pending_review') Submitted for marking
                    @elseif($attempt->passed) You passed!
                    @else Not quite there yet @endif
                </p>
                <p class="m-0 text-acpm-ink">
                    @if($attempt->status === 'pending_review')Some answers need to be marked by a facilitator. We will email you your final result.
                    @else You scored {{ rtrim(rtrim(number_format($attempt->score, 2), '0'), '.') }} of {{ rtrim(rtrim(number_format($attempt->max_score, 2), '0'), '.') }} points. The pass mark is {{ $quiz->pass_percent }}%.@endif
                </p>
                <div class="flex flex-wrap gap-3 pt-2">
                    <button type="button" wire:click="backToIntro" class="btn btn-outline btn-sm">{{ $attempt->passed ? 'Back to quiz' : 'Try again' }}</button>
                    @if($attempt->passed)<a href="{{ route('courses.resume', $quiz->course) }}" class="btn btn-primary btn-sm">Continue programme →</a>@endif
                </div>
            </div>
        </div>

        @if($quiz->show_feedback)
            <div class="flex flex-col gap-4">
                <p class="eyebrow">Review your answers</p>
                @foreach($questions as $i => $qq)
                    @php $r = $attempt->results[$qq->id] ?? []; @endphp
                    <div class="border border-acpm-line p-5 flex flex-col gap-2">
                        <div class="flex justify-between gap-4">
                            <p class="m-0 font-semibold">{{ $i + 1 }}. {{ \Illuminate\Support\Str::of(strip_tags($qq->prompt))->replace('{blank}', '_____') }}</p>
                            @if(! empty($r['pending']))<span class="chip chip-warn shrink-0">To be marked</span>
                            @elseif(! empty($r['correct']))<span class="chip chip-success shrink-0">Correct</span>
                            @else<span class="chip chip-danger shrink-0">{{ ($r['earned'] ?? 0) > 0 ? 'Partly correct' : 'Incorrect' }}</span>@endif
                        </div>
                        @if(! empty($r['feedback']))<p class="m-0 text-[15px] text-acpm-muted">{{ $r['feedback'] }}</p>@endif
                        @if($quiz->show_correct_answers && empty($r['correct']) && empty($r['pending']) && in_array($qq->type, ['single', 'true_false', 'multiple']))
                            <p class="m-0 text-[14px]"><span class="text-acpm-muted">Correct answer:</span> <strong>{{ $qq->answers->where('is_correct', true)->pluck('text')->implode(', ') }}</strong></p>
                        @endif
                        @if($qq->explanation)<p class="m-0 text-[14px] text-acpm-muted"><strong class="text-acpm-ink">Why:</strong> {{ $qq->explanation }}</p>@endif
                    </div>
                @endforeach
            </div>
        @endif
    @endif
</div>
