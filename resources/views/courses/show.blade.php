@php
    $steps = $outline->keyBy(fn ($o) => $o['step']->stepKey());
    $lessonCount = $course->lessons->count();
    $quizCount = $course->quizzes->count();
    $moduleCount = $course->sections->count();
    $user = auth()->user();
    $groups = $course->sections->map(fn ($s) => ['title' => $s->title, 'id' => $s->id]);
    if ($course->lessons->whereNull('section_id')->isNotEmpty() || $course->quizzes->whereNull('section_id')->whereNull('lesson_id')->isNotEmpty()) {
        $groups->push(['title' => $moduleCount ? 'Final assessment' : 'Programme content', 'id' => null]);
    }
    $stepsFor = function ($sectionId) use ($outline) {
        return $outline->filter(function ($o) use ($sectionId) {
            $s = $o['step'];
            if ($s instanceof \App\Models\Topic) return false;
            if ($s instanceof \App\Models\Quiz && $s->lesson_id) return false;
            return ($s->section_id ?? null) === $sectionId;
        });
    };
    $canAccess = $enrolment?->isActive() || $course->access_mode === 'open';
    $vatNote = trim((string) setting('vat_note')); // empty: no note
    $vatSuffix = \App\Support\Vat::priceSuffix(\App\Support\Vat::forCourse($course));
@endphp
<x-layout.app :seo="$course" active="programmes">
    <x-slot:head>
        <script type="application/ld+json">{!! json_encode(['@context' => 'https://schema.org', '@type' => 'Course', 'name' => $course->title, 'description' => $course->seoDescription(), 'provider' => ['@type' => 'Organization', 'name' => 'ACPM Training Hub', 'sameAs' => url('/')], 'offers' => ['@type' => 'Offer', 'category' => $course->isFree() ? 'Free' : 'Paid', 'price' => $course->effectivePriceCents() / 100, 'priceCurrency' => 'ZAR']] + ($rating['count'] ? ['aggregateRating' => ['@type' => 'AggregateRating', 'ratingValue' => $rating['avg'], 'reviewCount' => $rating['count']]] : []), JSON_UNESCAPED_SLASHES) !!}</script>
    </x-slot:head>

    {{-- Hero --}}
    <section class="bg-acpm-navy text-white relative overflow-hidden">
        @if($course->featured_image)
            <img src="{{ media_url($course->featured_image) }}" alt="" class="absolute inset-0 w-full h-full object-cover opacity-[.12]">
        @endif
        <div class="container-site relative pt-14 pb-[72px] flex flex-col gap-5">
            <x-breadcrumb dark :items="array_filter([['Programmes', route('catalogue')], $course->category ? [$course->category->name, route('catalogue.category', $course->category)] : null, [$course->title, null]])" />
            @if($course->category)
                <a href="{{ route('catalogue.category', $course->category) }}" class="self-start chip chip-gold !text-[13px] !px-3.5 no-underline hover:!text-acpm-ink">{{ $course->category->name }}</a>
            @endif
            <h1 class="m-0 max-w-[760px] font-heading font-semibold text-[clamp(34px,4.6vw,52px)] leading-[1.08] tracking-[-1px]">{{ $course->title }}</h1>
            @if($course->summary)<p class="m-0 max-w-[680px] text-[18px] text-acpm-on-navy">{{ $course->summary }}</p>@endif
            <div class="flex flex-wrap gap-x-8 gap-y-3 pt-2 text-[15px]">
                @if($course->duration_label)
                    <span class="flex items-center gap-2"><svg aria-hidden="true" width="18" height="18" viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="1.8"><circle cx="10" cy="10" r="7.5"/><path d="M10 5.5V10l3 2"/></svg>{{ $course->duration_label }}</span>
                @endif
                @if($course->cpd_credits > 0)<span class="flex items-center gap-2"><svg aria-hidden="true" width="18" height="18" viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M10 2.5 12.3 7l5 .7-3.6 3.5.9 5-4.6-2.4-4.6 2.4.9-5L2.7 7.7l5-.7z"/></svg>{{ $course->cpd_label }}</span>@endif
                <span class="flex items-center gap-2"><svg aria-hidden="true" width="18" height="18" viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="1.8"><rect x="2.5" y="4" width="15" height="10" rx="1.5"/><path d="M7 17.5h6"/></svg>{{ $course->format_label }}</span>
                @if($course->certificate_enabled)
                    <span class="flex items-center gap-2"><svg aria-hidden="true" width="18" height="18" viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M4 10.5 8 14.5 16 5.5"/></svg>PrivySeal certificate</span>
                @endif
                @if($rating['count'])
                    <a href="#reviews" class="flex items-center gap-2 text-white no-underline hover:text-acpm-gold-light"><span class="text-acpm-gold-light">★</span>{{ number_format($rating['avg'], 1) }} ({{ $rating['count'] }} {{ \Illuminate\Support\Str::plural('review', $rating['count']) }})</a>
                @endif
            </div>
        </div>
    </section>

    <section>
        <div class="container-site pb-24 flex flex-wrap items-start gap-12">
            <div class="flex-[999_1_560px] min-w-0 pt-14 flex flex-col gap-14 order-2 lg:order-1">

                <x-media-slider :slides="$course->mediaSlides()" :title="$course->title" />

                @if($announcements->isNotEmpty())
                    <div class="flex flex-col gap-3">
                        @foreach($announcements as $a)
                            <div class="alert alert-info">
                                <p class="m-0 font-semibold">{{ $a->title }} <span class="font-normal text-[13px] opacity-75">· {{ $a->created_at->diffForHumans() }}</span></p>
                                <p class="m-0 mt-1 text-acpm-ink">{{ $a->body }}</p>
                            </div>
                        @endforeach
                    </div>
                @endif

                @if($missingPrereqs->isNotEmpty())
                    <div class="alert alert-warn">
                        <p class="m-0 font-semibold">Complete these programmes first</p>
                        <ul class="m-0 mt-2 pl-5 list-disc">
                            @foreach($missingPrereqs as $p)<li><a href="{{ route('courses.show', $p) }}">{{ $p->title }}</a></li>@endforeach
                        </ul>
                    </div>
                @endif

                @if(! empty($course->learning_outcomes))
                    <div class="flex flex-col gap-5">
                        <h2 class="m-0 font-heading font-semibold text-[30px]">What you'll learn</h2>
                        <div class="grid gap-x-8 gap-y-3.5" style="grid-template-columns: repeat(auto-fill, minmax(260px, 1fr))">
                            @foreach($course->learning_outcomes as $outcome)
                                <p class="m-0 flex gap-3"><svg aria-hidden="true" width="20" height="20" viewBox="0 0 20 20" fill="none" stroke="#17663A" stroke-width="2" class="flex-none mt-[3px]"><path d="M4 10.5 8 14.5 16 5.5"/></svg>{{ is_array($outcome) ? ($outcome['text'] ?? '') : $outcome }}</p>
                            @endforeach
                        </div>
                    </div>
                @endif

                @if($course->description)
                    <div class="flex flex-col gap-5">
                        <h2 class="m-0 font-heading font-semibold text-[30px]">About this programme</h2>
                        <div class="prose-acpm" x-data="{ more: false }">
                            <div :class="more ? '' : 'max-h-[320px] overflow-hidden relative'" class="transition-all">
                                {!! $course->description !!}
                                <div x-show="!more" class="absolute bottom-0 inset-x-0 h-24 bg-gradient-to-t from-white to-transparent"></div>
                            </div>
                            <button type="button" @click="more=!more" class="mt-3 text-[15px] font-semibold text-acpm-link" x-text="more ? 'Show less' : 'Read more'"></button>
                        </div>
                    </div>
                @endif
                @if($cpdRows = $course->cpdDetails())
                    <div class="flex flex-col gap-4">
                        <h2 class="m-0 font-heading font-semibold text-[24px]">CPD validation</h2>
                        <table class="w-full border-collapse text-[15px] border border-acpm-line">
                            <tbody>
                                @foreach($cpdRows as $r)
                                    <tr class="border-b border-acpm-line"><th scope="row" class="text-left font-semibold p-3 w-[45%] align-top bg-acpm-surface">{{ $r['label'] }}</th><td class="p-3 align-top">{{ $r['value'] }}</td></tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif

                @if($course->format === 'bundle' && $course->bundledCourses->isNotEmpty())
                    <div class="flex flex-col gap-5">
                        <h2 class="m-0 font-heading font-semibold text-[30px]">Programmes in this bundle</h2>
                        <div class="grid gap-6" style="grid-template-columns: repeat(auto-fill, minmax(240px, 1fr))">
                            @foreach($course->bundledCourses as $bc)<x-course-card :course="$bc" :index="$loop->index" />@endforeach
                        </div>
                    </div>
                @endif

                {{-- Curriculum --}}
                @if($outline->isNotEmpty())
                    <div class="flex flex-col gap-5" x-data="{ open: 0 }">
                        <div class="flex flex-wrap justify-between items-baseline gap-2">
                            <h2 class="m-0 font-heading font-semibold text-[30px]">Curriculum</h2>
                            <p class="m-0 text-acpm-muted text-[15px]">
                                @if($moduleCount){{ $moduleCount }} {{ \Illuminate\Support\Str::plural('module', $moduleCount) }} · @endif{{ $lessonCount }} {{ \Illuminate\Support\Str::plural('lesson', $lessonCount) }}@if($quizCount) · {{ $quizCount }} {{ \Illuminate\Support\Str::plural('quiz', $quizCount) }}@endif
                            </p>
                        </div>
                        <div class="border border-acpm-line">
                            @foreach($groups as $gi => $group)
                                @php $items = $stepsFor($group['id']); @endphp
                                @continue($items->isEmpty())
                                <div class="border-b border-acpm-line last:border-b-0">
                                    <button type="button" @click="open = open === {{ $gi }} ? -1 : {{ $gi }}" :aria-expanded="(open === {{ $gi }}).toString()"
                                            class="w-full text-acpm-ink bg-acpm-surface px-[22px] py-[18px] flex justify-between items-center gap-4 text-left hover:bg-[#EEF1F5]">
                                        <span class="font-semibold">{{ $moduleCount && $group['id'] ? 'Module '.($gi + 1).': ' : '' }}{{ $group['title'] }}</span>
                                        <span class="flex items-center gap-3 text-[14px] text-acpm-muted shrink-0">
                                            {{ $items->count() }} {{ \Illuminate\Support\Str::plural('item', $items->count()) }}
                                            <span aria-hidden="true" class="text-[18px] w-4 text-center" x-text="open === {{ $gi }} ? '−' : '+'"></span>
                                        </span>
                                    </button>
                                    <div x-show="open === {{ $gi }}" x-collapse>
                                        @foreach($items as $o)
                                            @php
                                                $s = $o['step'];
                                                $locked = (bool) $o['lock'];
                                                $isQuiz = $s instanceof \App\Models\Quiz;
                                                $canOpen = ! $locked || ($s instanceof \App\Models\Lesson && $s->is_preview);
                                                $meta = $isQuiz ? $s->questions->count().' '.\Illuminate\Support\Str::plural('question', $s->questions->count()) : ($s->duration_label ?: ($s->topics->count() ? $s->topics->count().' topics' : ''));
                                            @endphp
                                            <{{ $canOpen ? 'a href='.$s->stepUrl() : 'div' }} class="flex items-center justify-between gap-4 px-[22px] py-3.5 border-t border-[#EEF1F5] text-acpm-ink no-underline text-[15px] {{ $canOpen ? 'hover:bg-acpm-surface' : '' }}">
                                                <span class="flex items-center gap-3 min-w-0">
                                                    @if($o['done'])
                                                        <span class="w-[18px] h-[18px] rounded-full bg-acpm-success text-white text-[11px] flex items-center justify-center shrink-0" aria-label="Completed">✓</span>
                                                    @elseif($isQuiz)
                                                        <svg aria-hidden="true" width="18" height="18" viewBox="0 0 20 20" fill="none" stroke="#4A5A6E" stroke-width="1.8" class="shrink-0"><rect x="3.5" y="2.5" width="13" height="15" rx="1"/><path d="M7 7h6M7 10.5h6M7 14h3"/></svg>
                                                    @elseif($s->video_url)
                                                        <svg aria-hidden="true" width="18" height="18" viewBox="0 0 20 20" fill="none" stroke="#4A5A6E" stroke-width="1.8" class="shrink-0"><circle cx="10" cy="10" r="7.5"/><path d="m8.5 7 4 3-4 3z"/></svg>
                                                    @else
                                                        <svg aria-hidden="true" width="18" height="18" viewBox="0 0 20 20" fill="none" stroke="#4A5A6E" stroke-width="1.8" class="shrink-0"><path d="M5 2.5h7l3.5 3.5v11.5H5z"/><path d="M8 10h5M8 13.5h5"/></svg>
                                                    @endif
                                                    <span class="truncate">{{ $s->title }}</span>
                                                    @if($s instanceof \App\Models\Lesson && $s->is_preview && ! $enrolment)<span class="chip chip-muted !py-0.5 !text-[11px]">Preview</span>@endif
                                                </span>
                                                <span class="flex items-center gap-2.5 text-acpm-muted text-[14px] shrink-0">
                                                    {{ $meta }}
                                                    @if($locked && ! $canOpen)
                                                        <svg aria-label="{{ $o['lock'] }}" width="16" height="16" viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="1.8"><title>{{ $o['lock'] }}</title><rect x="4" y="9" width="12" height="8.5"/><path d="M6.5 9V6.5a3.5 3.5 0 0 1 7 0V9"/></svg>
                                                    @endif
                                                </span>
                                            </{{ $canOpen ? 'a' : 'div' }}>
                                        @endforeach
                                    </div>
                                </div>
                            @endforeach
                        </div>
                    </div>
                @endif

                @if($course->facilitator)
                    <div class="flex flex-col gap-5">
                        <h2 class="m-0 font-heading font-semibold text-[30px]">Facilitator</h2>
                        <div class="flex flex-wrap gap-6 items-start p-7 border border-acpm-line">
                            @if($course->facilitator->photo)
                                <img src="{{ media_url($course->facilitator->photo) }}" alt="{{ $course->facilitator->name }}" class="w-24 h-24 rounded-full object-cover">
                            @else
                                <div class="w-24 h-24 rounded-full bg-acpm-line text-acpm-muted font-heading font-semibold text-[26px] flex items-center justify-center">{{ $course->facilitator->initials }}</div>
                            @endif
                            <div class="flex-[1_1_320px] flex flex-col gap-1.5">
                                <p class="m-0 font-semibold text-[19px]">{{ $course->facilitator->name }}</p>
                                @if($course->facilitator->title)<p class="m-0 text-acpm-muted text-[15px]">{{ $course->facilitator->title }}</p>@endif
                                @if($course->facilitator->bio)<div class="mt-2">{!! nl2br(e($course->facilitator->bio)) !!}</div>@endif
                            </div>
                        </div>
                    </div>
                @endif

                @if(\App\Services\ProgrammeSessions::setting($course, 'enabled'))
                    @include('courses.partials.sessions')
                @endif

                {{-- Reviews --}}
                <div id="reviews" class="flex flex-col gap-5 scroll-mt-6">
                    <div class="flex flex-wrap justify-between items-baseline gap-2">
                        <h2 class="m-0 font-heading font-semibold text-[30px]">Learner reviews</h2>
                        @if($rating['count'])<p class="m-0 text-acpm-muted"><span class="text-acpm-gold text-[18px]">★</span> <strong class="text-acpm-ink">{{ number_format($rating['avg'], 1) }}</strong> average from {{ $rating['count'] }} {{ \Illuminate\Support\Str::plural('review', $rating['count']) }}</p>@endif
                    </div>
                    @forelse($reviews as $r)
                        <figure class="m-0 p-6 border border-acpm-line flex flex-col gap-2">
                            <div class="flex items-center justify-between gap-3">
                                <span class="text-acpm-gold tracking-[2px]" aria-label="{{ $r->rating }} out of 5">{{ str_repeat('★', $r->rating) }}<span class="text-acpm-line-strong">{{ str_repeat('★', 5 - $r->rating) }}</span></span>
                                <span class="text-[13px] text-acpm-muted">{{ $r->created_at->format('M Y') }}</span>
                            </div>
                            @if($r->title)<p class="m-0 font-semibold">{{ $r->title }}</p>@endif
                            @if($r->body)<blockquote class="m-0 text-[15px]">{{ $r->body }}</blockquote>@endif
                            <figcaption class="text-[14px] text-acpm-muted">{{ $r->user->first_name }} {{ mb_substr((string) $r->user->last_name, 0, 1) }}.</figcaption>
                        </figure>
                    @empty
                        <p class="m-0 text-acpm-muted">No reviews yet. Enrolled learners can review a programme once they are halfway through.</p>
                    @endforelse

                    @if($enrolment && $enrolment->progress_percent >= 50)
                        <form method="POST" action="{{ route('courses.review', $course) }}" class="p-6 bg-acpm-surface border border-acpm-line flex flex-col gap-4" x-data="{ rating: {{ $myReview->rating ?? 0 }} }">
                            @csrf
                            <p class="m-0 font-semibold">{{ $myReview ? 'Update your review' : 'Review this programme' }}</p>
                            <div class="flex gap-1" role="radiogroup" aria-label="Rating">
                                @for($i = 1; $i <= 5; $i++)
                                    <label class="cursor-pointer text-[30px] leading-none" :class="rating >= {{ $i }} ? 'text-acpm-gold' : 'text-acpm-line-strong'">
                                        <input type="radio" name="rating" value="{{ $i }}" class="sr-only" x-model="rating" @checked(($myReview->rating ?? 0) === $i)>★<span class="sr-only">{{ $i }} stars</span>
                                    </label>
                                @endfor
                            </div>
                            <input name="title" class="field" placeholder="Headline (optional)" value="{{ $myReview->title ?? '' }}">
                            <textarea name="body" class="field !min-h-[100px]" placeholder="What did you find most valuable?">{{ $myReview->body ?? '' }}</textarea>
                            <div><button class="btn btn-primary btn-md">Submit review</button></div>
                        </form>
                    @endif
                </div>
            </div>

            {{-- Enrol card --}}
            <aside class="order-1 lg:order-2 flex-[1_1_340px] lg:max-w-[400px] w-full -mt-12 lg:sticky lg:top-6 bg-white border border-acpm-line shadow-[0_24px_48px_rgba(18,38,63,.12)] p-8 flex flex-col gap-5 z-10">
                @if($grant)
                    <div class="bg-[#EEF3FA] border border-acpm-navy p-5 flex flex-col gap-3">
                        <p class="m-0 font-semibold">{{ $grant->company ? 'Paid for by '.$grant->company->name : 'Included in your access' }}</p>
                        <p class="m-0 text-[14px] text-acpm-muted">{{ $grant->remaining() === null ? 'Start whenever you like.' : 'This uses 1 of your '.$grant->remaining().' remaining.' }}</p>
                        <form method="POST" action="{{ route('courses.start', $course) }}">@csrf<button class="btn btn-primary w-full" @disabled($missingPrereqs->isNotEmpty())>Start this programme</button></form>
                    </div>
                @endif
                @if($enrolment)
                    <div class="flex flex-col gap-3">
                        <p class="m-0 text-acpm-muted text-[14px]">{{ $enrolment->completed_at ? 'Completed '.$enrolment->completed_at->format('j M Y') : 'Your progress' }}</p>
                        <p class="m-0 font-heading text-[40px] font-semibold leading-[1.1]">{{ (int) $enrolment->progress_percent }}%</p>
                        <span role="progressbar" aria-valuenow="{{ (int) $enrolment->progress_percent }}" aria-valuemin="0" aria-valuemax="100" class="progress"><span style="width: {{ (int) $enrolment->progress_percent }}%"></span></span>
                        @if($enrolment->expires_at)<p class="m-0 text-[13px] {{ $enrolment->isActive() ? 'text-acpm-muted' : 'text-acpm-danger font-semibold' }}">{{ $enrolment->isActive() ? 'Access until' : 'Access expired' }} {{ $enrolment->expires_at->format('j F Y') }}</p>@endif
                    </div>
                    @if($enrolment->isActive() && $resume)
                        <a href="{{ route('courses.resume', $course) }}" class="btn btn-primary">{{ $enrolment->progress_percent > 0 ? ($enrolment->completed_at ? 'Review programme' : 'Continue learning') : 'Start learning' }}</a>
                    @elseif(! $enrolment->isActive() && $course->isPurchasable())
                        <form method="POST" action="{{ route('cart.add-course', $course) }}">@csrf<button class="btn btn-primary w-full">Renew access</button></form>
                    @endif
                    @if($c = $user->certificates()->where('course_id', $course->id)->whereNull('revoked_at')->first())
                        <a href="{{ route('certificates.download', $c) }}" class="btn btn-outline">Download certificate</a>
                    @endif
                @else
                    <div class="flex flex-col gap-1">
                        <p class="m-0 text-acpm-muted text-[14px]">Programme fee</p>
                        <p class="m-0 font-heading text-[40px] font-semibold leading-[1.1]">
                            {{ $course->price_label }}
                            @if($course->sale_price_cents !== null && $course->sale_price_cents < $course->price_cents && ! $course->isFree())
                                <s class="text-[20px] text-acpm-muted font-normal">{{ money($course->price_cents) }}</s>
                            @endif
                        </p>
                        @if(! $course->isFree() && $course->access_mode !== 'closed' && ($course->member_price_cents !== null || $vatSuffix || $vatNote !== ''))
                            <p class="m-0 text-acpm-muted text-[14px]">
                                {{ collect([$course->member_price_cents !== null ? 'ACPM members: '.money($course->member_price_cents) : null, $vatSuffix ? 'Prices '.$vatSuffix.', added at checkout.' : null, $vatNote ?: null])->filter()->implode(' · ') }}
                            </p>
                        @endif
                    </div>

                    @if($course->isPurchasable())
                        <form method="POST" action="{{ route('cart.add-course', $course) }}" class="flex flex-col gap-3">@csrf
                            <button class="btn btn-primary w-full" @disabled($missingPrereqs->isNotEmpty())>Enrol now</button>
                        </form>
                    @elseif($course->access_mode === 'closed')
                        <a href="{{ route('contact') }}" class="btn btn-primary">Request access</a>
                    @elseif($course->access_mode === 'open')
                        <a href="{{ $resume?->stepUrl() ?? '#' }}" class="btn btn-primary">Start learning</a>
                    @else
                        @auth
                            <form method="POST" action="{{ route('courses.enrol', $course) }}">@csrf
                                <button class="btn btn-primary w-full" @disabled($missingPrereqs->isNotEmpty())>Enrol now – free</button>
                            </form>
                        @else
                            <a href="{{ route('register', ['redirect' => url()->current()]) }}" class="btn btn-primary">Enrol now – free</a>
                            <p class="m-0 -mt-2 text-[13px] text-acpm-muted text-center">Already registered? <a href="{{ route('login', ['redirect' => url()->current()]) }}">Log in</a></p>
                        @endauth
                    @endif

                    @if($course->isPurchasable() && ($bundle = \App\Models\Product::where('type', 'bundle')->where('is_active', true)->whereHas('courses', fn ($q) => $q->whereKey($course->id))->first()))
                        <form method="POST" action="{{ route('cart.add', $bundle) }}">@csrf<button class="btn btn-outline w-full">Add to CPD bundle</button></form>
                    @endif
                    @if($course->isPurchasable() && setting('gifting_enabled', true))
                        <a href="{{ route('cart.add-course', ['course' => $course, 'gift' => 1]) }}" onclick="event.preventDefault(); this.nextElementSibling.submit()" class="text-center text-[14px] font-semibold text-acpm-link">Buy as a gift or for your team →</a>
                        <a href="{{ route('company.index') }}" class="text-center text-[14px] font-semibold text-acpm-link -mt-2">Training a whole team? Use a corporate account →</a>
                        <form method="POST" action="{{ route('cart.add-course', $course) }}" class="hidden">@csrf<input type="hidden" name="gift" value="1"></form>
                    @endif
                @endif

                <div class="h-px bg-acpm-line"></div>
                <p class="m-0 text-[13px] font-semibold tracking-[1px] text-acpm-muted">THIS PROGRAMME INCLUDES</p>
                <ul class="m-0 p-0 list-none flex flex-col gap-2.5 text-[15px]">
                    @foreach(array_filter(array_merge([
                        $course->cpd_credits > 0 ? $course->cpd_label : null,
                        $course->certificate_enabled ? 'Verifiable PrivySeal digital certificate' : null,
                        $course->access_days ? $course->access_days.' days of access' : 'Lifetime access',
                        $lessonCount ? $lessonCount.' '.\Illuminate\Support\Str::plural('lesson', $lessonCount) : null,
                    ], array_filter((array) $course->includes, fn ($i) => ! preg_match('/cpd credit|privyseal/i', is_array($i) ? ($i['text'] ?? '') : (string) $i)))) as $inc)
                        <li class="flex gap-2.5"><svg aria-hidden="true" width="18" height="18" viewBox="0 0 20 20" fill="none" stroke="#17663A" stroke-width="2" class="shrink-0 mt-[3px]"><path d="M4 10.5 8 14.5 16 5.5"/></svg>{{ is_array($inc) ? ($inc['text'] ?? '') : $inc }}</li>
                    @endforeach
                </ul>
                @if($nextSession)
                    <div class="p-4 bg-acpm-surface text-[14px] text-acpm-muted flex flex-col gap-1">
                        <span>Next live session: <strong class="text-acpm-ink">{{ $nextSession->starts_at->format('D j M Y, H:i') }}</strong></span>
                        <a href="{{ route('sessions.ics', $nextSession) }}" class="font-semibold">Add to calendar</a>
                    </div>
                @endif
                <div class="flex items-center justify-between gap-3 pt-1 text-[14px]">
                    @auth
                        <form method="POST" action="{{ route('courses.wishlist', $course) }}">@csrf
                            <button class="flex items-center gap-1.5 font-semibold {{ $inWishlist ? 'text-acpm-gold' : 'text-acpm-muted hover:text-acpm-ink' }}">
                                <svg width="18" height="18" viewBox="0 0 24 24" fill="{{ $inWishlist ? 'currentColor' : 'none' }}" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M6 3h12v18l-6-4-6 4z"/></svg>{{ $inWishlist ? 'Saved' : 'Save for later' }}
                            </button>
                        </form>
                    @endauth
                    <div class="flex items-center gap-1 ml-auto" x-data="{ copied: false }">
                        <span class="text-acpm-muted mr-1">Share</span>
                        <a class="w-9 h-9 border border-acpm-line flex items-center justify-center text-acpm-muted hover:text-acpm-navy" target="_blank" rel="noopener" href="https://www.linkedin.com/sharing/share-offsite/?url={{ urlencode($course->url) }}" aria-label="Share on LinkedIn"><x-social-icon network="linkedin" /></a>
                        <a class="w-9 h-9 border border-acpm-line flex items-center justify-center text-acpm-muted hover:text-acpm-navy" target="_blank" rel="noopener" href="https://wa.me/?text={{ urlencode($course->title.' '.$course->url) }}" aria-label="Share on WhatsApp"><svg width="17" height="17" viewBox="0 0 24 24" fill="currentColor"><path d="M17.5 14.4c-.3-.2-1.8-.9-2-1s-.5-.2-.7.2-.8 1-1 1.2-.4.2-.7 0a8 8 0 0 1-4-3.5c-.3-.5.3-.5.9-1.6.1-.2 0-.4 0-.5l-1-2.2c-.2-.6-.5-.5-.7-.5h-.6a1.1 1.1 0 0 0-.8.4 3.4 3.4 0 0 0-1 2.5 5.9 5.9 0 0 0 1.2 3.1 13.4 13.4 0 0 0 5.2 4.6c1.9.8 2.7.9 3.6.7a3.1 3.1 0 0 0 2-1.4 2.5 2.5 0 0 0 .2-1.4c-.1-.1-.3-.2-.6-.4zM12 2a10 10 0 0 0-8.6 15.1L2 22l5-1.3A10 10 0 1 0 12 2z"/></svg></a>
                        <button type="button" class="w-9 h-9 border border-acpm-line flex items-center justify-center text-acpm-muted hover:text-acpm-navy" @click="navigator.clipboard.writeText(@js($course->url)); copied = true; setTimeout(() => copied = false, 1600)" :aria-label="copied ? 'Link copied' : 'Copy link'">
                            <svg x-show="!copied" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M10 14a5 5 0 0 0 7 0l3-3a5 5 0 0 0-7-7l-1 1M14 10a5 5 0 0 0-7 0l-3 3a5 5 0 0 0 7 7l1-1"/></svg>
                            <span x-show="copied" class="text-acpm-success text-[13px]">✓</span>
                        </button>
                    </div>
                </div>
            </aside>
        </div>
    </section>

    @if($related->isNotEmpty())
        <section class="bg-acpm-surface border-t border-acpm-line">
            <div class="container-site py-20 flex flex-col gap-8">
                <h2 class="h-section !text-[32px]">You might also like</h2>
                <div class="grid gap-6" style="grid-template-columns: repeat(auto-fill, minmax(260px, 1fr))">
                    @foreach($related as $rc)<x-course-card :course="$rc" :index="$loop->index" />@endforeach
                </div>
            </div>
        </section>
    @endif
</x-layout.app>
