@props(['enrolment'])
@php $course = $enrolment->course; $pct = (int) $enrolment->progress_percent; @endphp
<a href="{{ route('courses.resume', $course) }}" class="card card-hover p-6 flex flex-col gap-3.5 text-acpm-ink no-underline hover:text-acpm-ink">
    <span class="text-[13px] font-semibold text-acpm-muted">{{ $course->category?->name ?? $course->format_label }}</span>
    <span class="font-semibold text-[18px] leading-[1.35]">{{ $course->title }}</span>
    <span role="progressbar" aria-label="Progress" aria-valuenow="{{ $pct }}" aria-valuemin="0" aria-valuemax="100" class="progress"><span style="width: {{ $pct }}%"></span></span>
    <span class="flex justify-between text-[14px] text-acpm-muted">
        <span>{{ $pct }}% complete @if($enrolment->expires_at)<span class="text-[12px]"> · access to {{ $enrolment->expires_at->format('j M Y') }}</span>@endif</span>
        <span class="text-acpm-link font-semibold">{{ $pct > 0 ? 'Resume' : 'Start' }} →</span>
    </span>
</a>
