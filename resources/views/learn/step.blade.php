@php
    use App\Models\Lesson; use App\Models\Quiz; use App\Models\Topic;
    $pct = (int) ($enrolment->progress_percent ?? 0);
    $type = $step->stepType();
    $embed = \App\Support\Media::embed($step->video_url ?? null);
    $eyebrow = collect([
        $sectionNumber ? 'MODULE '.$sectionNumber : null,
        $step instanceof Lesson && $lessonNumber ? 'LESSON '.$lessonNumber.' OF '.$lessonTotal : null,
        $step instanceof Topic ? 'TOPIC · '.strtoupper($step->lesson->title) : null,
        $step instanceof Quiz ? 'ASSESSMENT' : null,
    ])->filter()->implode(' · ');
    // group outline by module for the sidebar
    $byModule = $outline->groupBy(function ($o) {
        $s = $o['step'];
        $l = $s instanceof Lesson ? $s : ($s instanceof Topic ? $s->lesson : $s->lesson);
        return $l?->section_id ?? ($s->section_id ?? 0);
    });
    $sectionTitles = $course->sections->pluck('title', 'id');
    $currentModuleKey = ($step instanceof Lesson ? $step : ($step instanceof Topic ? $step->lesson : $step->lesson))?->section_id ?? ($step->section_id ?? 0);
@endphp
<x-layout.app :title="$step->title.' – '.$course->title" active="programmes" :protected="true" noindex bodyClass="bg-white">
    <div x-data="{ focus: localStorage.getItem('acpm_focus') === '1', outlineOpen: false }" x-init="$watch('focus', v => localStorage.setItem('acpm_focus', v ? '1' : '0'))">

        {{-- Course bar --}}
        <div class="border-b border-acpm-line bg-acpm-surface sticky top-0 z-30">
            <div class="container-lesson py-4 flex flex-wrap items-center justify-between gap-x-8 gap-y-3">
                <div class="flex items-center gap-3 min-w-0">
                    <button type="button" class="lg:hidden w-10 h-10 border border-acpm-line-strong bg-white flex items-center justify-center" @click="outlineOpen=!outlineOpen" aria-label="Programme outline">
                        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M4 6h16M4 12h16M4 18h10"/></svg>
                    </button>
                    <a href="{{ route('courses.show', $course) }}" class="text-acpm-ink no-underline font-semibold truncate hover:text-acpm-navy">← {{ $course->title }}</a>
                </div>
                <div class="flex items-center gap-5 flex-[0_1_460px]">
                    @if($enrolment)
                        <div class="flex-1 flex items-center gap-3.5 text-[14px] text-acpm-muted">
                            <div role="progressbar" aria-label="Programme progress" aria-valuenow="{{ $pct }}" aria-valuemin="0" aria-valuemax="100" class="progress flex-1"><span style="width: {{ $pct }}%"></span></div>
                            <span class="whitespace-nowrap"><strong class="text-acpm-ink">{{ $pct }}%</strong> complete</span>
                        </div>
                    @endif
                    <button type="button" @click="focus=!focus" class="hidden lg:flex items-center gap-2 text-[14px] font-semibold text-acpm-muted hover:text-acpm-ink whitespace-nowrap" :aria-pressed="focus.toString()">
                        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M4 9V4h5M20 9V4h-5M4 15v5h5M20 15v5h-5"/></svg>
                        <span x-text="focus ? 'Exit focus' : 'Focus mode'"></span>
                    </button>
                </div>
            </div>
        </div>

        <div class="container-lesson pt-10 pb-24 flex flex-wrap items-start gap-10" :class="focus && 'max-w-[1000px]'">
            {{-- Outline --}}
            <nav aria-label="Programme outline" x-show="!focus || outlineOpen" :class="outlineOpen ? 'fixed inset-0 z-40 bg-white overflow-y-auto p-4 lg:static lg:p-0' : 'hidden lg:block'"
                 class="flex-[1_1_280px] lg:max-w-[320px] lg:sticky lg:top-[90px] lg:max-h-[calc(100vh-110px)] lg:overflow-y-auto text-[15px]">
                <div class="lg:hidden flex justify-end mb-2"><button type="button" class="btn btn-outline btn-sm" @click="outlineOpen=false">Close</button></div>
                <div class="border border-acpm-line">
                    @foreach($byModule as $moduleKey => $items)
                        <div x-data="{ open: {{ $moduleKey == $currentModuleKey ? 'true' : 'false' }} }">
                            <button type="button" @click="open=!open" class="w-full text-left px-5 py-4 bg-acpm-surface font-semibold border-b border-acpm-line flex justify-between gap-3 {{ $moduleKey == $currentModuleKey ? 'text-acpm-ink' : 'text-acpm-muted' }}" :aria-expanded="open.toString()">
                                <span>{{ $moduleKey ? 'Module '.($course->sections->search(fn ($s) => $s->id == $moduleKey) + 1).': '.$sectionTitles[$moduleKey] : ($course->sections->isNotEmpty() ? 'Final assessment' : 'Programme content') }}</span>
                                <span class="text-[13px] font-normal shrink-0">{{ $items->where('done', true)->count() }}/{{ $items->count() }}</span>
                            </button>
                            <div x-show="open" x-collapse>
                                @foreach($items as $o)
                                    @php
                                        $s = $o['step'];
                                        $status = $o['status'];
                                        $isCurrent = str_contains($status, 'current');
                                        $locked = $status === 'locked';
                                        $indent = $s instanceof Topic || ($s instanceof Quiz && $s->lesson_id);
                                    @endphp
                                    <{{ $locked ? 'div' : 'a href='.$s->stepUrl() }} @if($isCurrent) aria-current="page" @endif title="{{ $o['lock'] }}"
                                        class="flex items-center gap-3 py-3.5 pr-5 border-b border-[#EEF1F5] no-underline {{ $indent ? 'pl-11 text-[14px]' : 'pl-5' }} {{ $isCurrent ? 'bg-[#EEF3FA] font-semibold shadow-[inset_3px_0_0_#012D6B] text-acpm-ink' : ($locked ? 'text-acpm-muted cursor-not-allowed' : 'text-acpm-ink hover:bg-[#EEF1F5]') }}">
                                        @if($o['done'])
                                            <span aria-label="Completed" class="flex-none w-[22px] h-[22px] rounded-full bg-acpm-success text-white text-[12px] font-bold flex items-center justify-center">✓</span>
                                        @elseif($locked)
                                            <span aria-label="Locked" class="flex-none w-[22px] h-[22px] flex items-center justify-center text-acpm-muted"><svg width="14" height="14" viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="2"><rect x="4" y="9" width="12" height="8.5"/><path d="M6.5 9V6.5a3.5 3.5 0 0 1 7 0V9"/></svg></span>
                                        @else
                                            <span aria-hidden="true" class="flex-none w-[22px] h-[22px] rounded-full {{ $isCurrent ? 'border-2 border-acpm-navy' : 'border-2 border-acpm-line-strong' }}"></span>
                                        @endif
                                        <span class="flex-1 min-w-0">{{ $s->title }}</span>
                                        @if($s instanceof Quiz)<span class="text-[11px] font-semibold text-acpm-muted uppercase">Quiz</span>@endif
                                    </{{ $locked ? 'div' : 'a' }}>
                                @endforeach
                            </div>
                        </div>
                    @endforeach
                </div>
            </nav>

            {{-- Content --}}
            <article class="flex-[999_1_560px] min-w-0 flex flex-col gap-7">
                <div class="flex flex-col gap-2">
                    @if($eyebrow)<p class="eyebrow !tracking-[1px]">{{ $eyebrow }}</p>@endif
                    <div class="flex items-start justify-between gap-4">
                        <h1 class="m-0 font-heading font-semibold text-[clamp(30px,3.4vw,40px)] leading-[1.15] tracking-[-.6px]">{{ $step->title }}</h1>
                        @auth
                            <livewire:bookmark-toggle :type="$type" :id="$step->id" :key="'bm'.$step->stepKey()" />
                        @endauth
                    </div>
                </div>

                @if($step instanceof Quiz)
                    <livewire:quiz-player :quiz="$step" :key="'quiz'.$step->id" />
                @else
                    @if($embed)
                        <div class="relative w-full aspect-video bg-acpm-video overflow-hidden" data-watermark="dark" data-protect
                             x-data="videoTracker({ provider: @js($embed['provider']), type: @js($type), id: {{ $step->id }}, start: {{ (int) ($progressRow->last_position_seconds ?? 0) }}, url: @js(route('learn.video')), tracking: {{ $enrolment ? 'true' : 'false' }} })">
                            @if($embed['provider'] === 'file')
                                <video x-ref="player" src="{{ $embed['src'] }}" controls controlsList="nodownload noplaybackrate" disablePictureInPicture oncontextmenu="return false" class="absolute inset-0 w-full h-full"></video>
                            @else
                                <iframe x-ref="player" src="{{ $embed['src'] }}" title="{{ $step->title }} video" class="absolute inset-0 w-full h-full border-0" allow="autoplay; fullscreen; picture-in-picture; encrypted-media" allowfullscreen referrerpolicy="strict-origin-when-cross-origin"></iframe>
                            @endif
                        </div>
                        @if($step->video_completion_required ?? false)
                            <p class="m-0 -mt-4 text-[13px] text-acpm-muted flex items-center gap-2"><svg width="14" height="14" viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="2"><circle cx="10" cy="10" r="7.5"/><path d="M10 6v4.5M10 13.5v.5"/></svg>Watch the video to the end to complete this step. Your position is saved automatically.</p>
                        @endif
                    @endif

                    <div x-data="{ tab: 'overview' }" class="flex flex-col gap-6">
                        @auth
                            <div class="flex gap-0 border-b border-acpm-line text-[15px] font-semibold overflow-x-auto" role="tablist">
                                @foreach(array_filter(['overview' => 'Overview', 'notes' => 'My notes', 'discussion' => setting('discussions_enabled', true) ? 'Discussion' : null, 'transcript' => ! empty($step->transcript) ? 'Transcript' : null]) as $k => $label)
                                    <button type="button" role="tab" @click="tab='{{ $k }}'" :aria-selected="(tab==='{{ $k }}').toString()" class="px-5 py-3 border-b-2 -mb-px whitespace-nowrap" :class="tab==='{{ $k }}' ? 'border-acpm-navy text-acpm-ink' : 'border-transparent text-acpm-muted hover:text-acpm-ink'">{{ $label }}</button>
                                @endforeach
                            </div>
                        @endauth

                        <div x-show="tab==='overview'" class="flex flex-col gap-7">
                            @if($step->body)
                                <div class="prose-acpm relative" data-protect data-watermark>{!! $step->body !!}</div>
                            @endif

                            @php([$viewOnly, $downloads] = $materials->partition('view_only'))
                            @if($viewOnly->isNotEmpty())
                                <div class="flex flex-col gap-3">
                                    <div class="flex flex-col gap-1">
                                        <p class="eyebrow !tracking-[1px]">READ ONLINE</p>
                                        <p class="m-0 text-[14px] text-acpm-muted">These materials are for viewing on this site only.</p>
                                    </div>
                                    @foreach($viewOnly as $m)
                                        <x-flipbook :name="$m['name']" :url="$m['url']" :open="$viewOnly->count() === 1" />
                                    @endforeach
                                </div>
                            @endif

                            @if($downloads->isNotEmpty())
                                <div class="flex flex-col gap-3 max-w-[760px]">
                                    <p class="eyebrow !tracking-[1px]">{{ $type === 'topic' ? 'TOPIC' : 'LESSON' }} MATERIALS</p>
                                    @foreach($downloads as $m)
                                        <a href="{{ $m['url'] }}" class="flex justify-between items-center gap-4 px-5 py-4 border border-acpm-line text-acpm-ink no-underline hover:border-acpm-ink">
                                            <span class="flex items-center gap-3 min-w-0">
                                                <svg width="20" height="20" viewBox="0 0 20 20" fill="none" stroke="#4A5A6E" stroke-width="1.8" class="shrink-0"><path d="M5 2.5h7l3.5 3.5v11.5H5z"/><path d="M12 2.5V6h3.5"/></svg>
                                                <span class="font-semibold truncate">{{ $m['name'] }}</span>
                                                @if($m['size'])<span class="text-[13px] text-acpm-muted shrink-0">{{ \Illuminate\Support\Number::fileSize($m['size']) }}</span>@endif
                                            </span>
                                            <span class="text-acpm-link text-[14px] font-semibold shrink-0">Download</span>
                                        </a>
                                    @endforeach
                                </div>
                            @endif

                            @if($step instanceof Lesson && $step->assignment_enabled && $enrolment)
                                <div class="max-w-[760px] border border-acpm-line">
                                    <div class="px-6 py-4 bg-acpm-surface border-b border-acpm-line flex justify-between items-center gap-3">
                                        <p class="m-0 font-semibold">Assignment</p>
                                        @if($a = $assignments->first())
                                            <span class="chip {{ ['approved' => 'chip-success', 'rejected' => 'chip-danger'][$a->status] ?? 'chip-warn' }}">{{ ucfirst($a->status) }}</span>
                                        @endif
                                    </div>
                                    <div class="p-6 flex flex-col gap-5">
                                        @foreach($assignments as $a)
                                            <div class="flex flex-col gap-2 pb-4 border-b border-acpm-line last:border-0 last:pb-0">
                                                <div class="flex flex-wrap justify-between gap-2 text-[15px]">
                                                    <a href="{{ route('assignments.file', $a) }}" class="font-semibold">{{ $a->original_name }}</a>
                                                    <span class="text-acpm-muted text-[13px]">{{ $a->created_at->format('j M Y H:i') }}@if($a->grade !== null) · Grade {{ $a->grade }}@endif</span>
                                                </div>
                                                @if($a->feedback)<div class="alert alert-info !text-[14px]"><strong>Facilitator feedback:</strong> {{ $a->feedback }}</div>@endif
                                                @foreach($a->comments as $c)<p class="m-0 text-[14px] text-acpm-muted"><strong class="text-acpm-ink">{{ $c->user->first_name }}:</strong> {{ $c->body }}</p>@endforeach
                                            </div>
                                        @endforeach
                                        @if(! $assignments->contains('status', 'approved'))
                                            <form method="POST" action="{{ route('assignments.upload', $step) }}" enctype="multipart/form-data" class="flex flex-col gap-3">
                                                @csrf
                                                <label class="field-label !mb-0" for="assignment-file">Upload your assignment</label>
                                                <input id="assignment-file" type="file" name="file" required class="field !py-2.5 file:mr-4 file:border-0 file:bg-acpm-navy file:text-white file:px-4 file:py-2 file:font-semibold">
                                                <p class="field-help !mt-0">PDF, Word, Excel, PowerPoint, images or ZIP · max 20 MB</p>
                                                <textarea name="comment" class="field !min-h-[80px]" placeholder="Add a note for your facilitator (optional)"></textarea>
                                                @error('file')<p class="field-error">{{ $message }}</p>@enderror
                                                <div><button class="btn btn-primary btn-md">Submit assignment</button></div>
                                            </form>
                                        @endif
                                    </div>
                                </div>
                            @endif
                        </div>

                        @auth
                            <div x-show="tab==='notes'" x-cloak><livewire:lesson-notes :course-id="$course->id" :type="$type" :id="$step->id" :key="'notes'.$step->stepKey()" /></div>
                            @if(setting('discussions_enabled', true))
                                <div x-show="tab==='discussion'" x-cloak><livewire:discussion :type="$type" :id="$step->id" :key="'disc'.$step->stepKey()" /></div>
                            @endif
                            @if(! empty($step->transcript))
                                <div x-show="tab==='transcript'" x-cloak class="prose-acpm !text-[15px] max-h-[480px] overflow-y-auto border border-acpm-line p-6" data-protect>{!! nl2br(e($step->transcript)) !!}</div>
                            @endif
                        @endauth
                    </div>
                @endif

                {{-- Navigation --}}
                <div class="flex flex-wrap justify-between items-center gap-3 pt-6 border-t border-acpm-line">
                    @if($prev)
                        <a href="{{ $prev->stepUrl() }}" class="btn btn-outline btn-md">← Previous{{ $prev instanceof Quiz ? '' : ' lesson' }}</a>
                    @else
                        <span></span>
                    @endif

                    @if($enrolment && ! ($step instanceof Quiz))
                        <livewire:step-actions :type="$type" :id="$step->id" :key="'act'.$step->stepKey()" />
                    @endif

                    @if($next)
                        <a href="{{ $next->stepUrl() }}" class="btn btn-primary btn-md">Next{{ $next instanceof Quiz ? ': quiz' : ($next instanceof Topic ? ' topic' : ' lesson') }} →</a>
                    @elseif($enrolment)
                        <a href="{{ route('courses.show', $course) }}" class="btn btn-primary btn-md">Finish programme →</a>
                    @endif
                </div>
            </article>
        </div>
    </div>
</x-layout.app>
