@auth
    @php $enrolments = auth()->user()->enrolments()->with('course.category')->whereNull('completed_at')->latest('updated_at')->limit((int) ($attrs['limit'] ?? 3))->get(); @endphp
    @if($enrolments->isNotEmpty())
        <div class="grid gap-4" style="grid-template-columns: repeat(auto-fill, minmax(300px, 1fr))">
            @foreach($enrolments as $e)
                <x-progress-card :enrolment="$e" />
            @endforeach
        </div>
    @else
        <p class="text-acpm-muted">You have no programmes in progress. <a href="{{ route('catalogue') }}" class="link-strong">Find a programme</a></p>
    @endif
@else
    <div class="card p-6 flex flex-wrap items-center justify-between gap-4">
        <p class="m-0">Sign in to see your learning progress.</p>
        <a href="{{ route('login') }}" class="btn btn-primary btn-sm">Log in</a>
    </div>
@endauth
