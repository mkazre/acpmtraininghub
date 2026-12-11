<x-layout.account :title="$group->name" :heading="$group->name" eyebrow="Team dashboard">
    <x-slot:actions><a href="{{ route('team.export', $group) }}" class="btn btn-outline btn-md">Export progress (CSV)</a></x-slot:actions>
    @php
        $completions = $enrolments->flatten()->whereNotNull('completed_at')->count();
        $avg = round($enrolments->flatten()->avg('progress_percent') ?? 0);
    @endphp
    <div class="grid gap-4" style="grid-template-columns: repeat(auto-fit, minmax(180px, 1fr))">
        <div class="card p-6"><p class="m-0 text-[14px] text-acpm-muted">Seats assigned</p><p class="m-0 font-heading text-[36px] font-semibold">{{ $seatsUsed }}<span class="text-[20px] text-acpm-muted font-normal">{{ $group->seats ? ' / '.$group->seats : '' }}</span></p></div>
        <div class="card p-6"><p class="m-0 text-[14px] text-acpm-muted">Average progress</p><p class="m-0 font-heading text-[36px] font-semibold">{{ $avg }}%</p></div>
        <div class="card p-6"><p class="m-0 text-[14px] text-acpm-muted">Completions</p><p class="m-0 font-heading text-[36px] font-semibold">{{ $completions }}</p></div>
        <div class="card p-6"><p class="m-0 text-[14px] text-acpm-muted">Programmes</p><p class="m-0 text-[15px] font-semibold mt-2">{{ $group->courses->pluck('title')->implode(', ') }}</p></div>
    </div>

    @if(! $group->seats || $seatsUsed < $group->seats)
        <form method="POST" action="{{ route('team.members.add', $group) }}" class="card p-7 flex flex-col gap-3">
            @csrf
            <label for="emails" class="font-semibold">Assign seats</label>
            <p class="m-0 text-[14px] text-acpm-muted">Enter one or more email addresses (separated by commas or new lines). New people receive an invitation to set their password and are enrolled automatically.</p>
            <textarea id="emails" name="emails" class="field !min-h-[90px]" placeholder="thandi@company.co.za, pieter@company.co.za"></textarea>
            @error('emails')<p class="field-error">{{ $message }}</p>@enderror
            <div><button class="btn btn-primary btn-md">Add &amp; enrol</button></div>
        </form>
    @endif

    <div class="overflow-x-auto bg-white border border-acpm-line">
        <table class="table-acpm min-w-[720px]">
            <thead><tr><th>Team member</th>@foreach($group->courses as $c)<th>{{ \Illuminate\Support\Str::limit($c->title, 32) }}</th>@endforeach<th class="!text-right"></th></tr></thead>
            <tbody>
                @forelse($group->members as $m)
                    <tr>
                        <td><span class="font-semibold block">{{ $m->name }}</span><span class="text-[13px] text-acpm-muted">{{ $m->email }} · last active {{ $m->last_activity_at?->diffForHumans() ?? 'never' }}</span></td>
                        @foreach($group->courses as $c)
                            @php $e = ($enrolments[$m->id] ?? collect())->firstWhere('course_id', $c->id); @endphp
                            <td class="min-w-[160px]">
                                @if($e)
                                    <span class="progress mb-1.5"><span style="width: {{ $e->progress_percent }}%"></span></span>
                                    <span class="text-[13px] {{ $e->completed_at ? 'text-acpm-success font-semibold' : 'text-acpm-muted' }}">{{ $e->completed_at ? '✓ Completed '.$e->completed_at->format('j M') : $e->progress_percent.'%' }}</span>
                                @else<span class="text-acpm-muted text-[13px]">—</span>@endif
                            </td>
                        @endforeach
                        <td class="text-right"><form method="POST" action="{{ route('team.members.remove', [$group, $m]) }}" onsubmit="return confirm('Remove {{ $m->name }} and free their seat?')">@csrf @method('DELETE')<button class="text-[14px] font-semibold text-acpm-muted hover:text-acpm-danger">Remove</button></form></td>
                    </tr>
                @empty
                    <tr><td colspan="{{ $group->courses->count() + 2 }}" class="text-center text-acpm-muted !py-10">No team members yet. Assign your first seat above.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</x-layout.account>
