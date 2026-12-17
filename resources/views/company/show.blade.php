@php use Illuminate\Support\Str; @endphp
<x-layout.account :title="$company->name" :heading="$company->name" eyebrow="Corporate account">
    <x-slot:actions>
        @if($ready)<a href="{{ route('company.export', $company) }}" class="btn btn-outline btn-md">Export training (CSV)</a>@endif
    </x-slot:actions>

    @if($managed->count() > 1)
        <div class="flex flex-wrap gap-2">
            @foreach($managed as $c)<a href="{{ route('company.index', ['company' => $c->id]) }}" class="btn btn-sm {{ $c->is($company) ? 'btn-primary' : 'btn-outline' }}">{{ $c->name }}</a>@endforeach
        </div>
    @endif

    @if($company->status === 'pending')
        <div class="alert alert-warn">There is already a company with this name on our system, so ACPM is checking this account. We will contact you soon.</div>
    @elseif($company->status === 'suspended')
        <div class="alert alert-error">This corporate account is suspended. Please contact <a href="mailto:{{ setting('contact_email', 'admin@acpm.co.za') }}">{{ setting('contact_email', 'admin@acpm.co.za') }}</a>.</div>
    @elseif(! $ready)
        <div class="alert alert-warn flex flex-wrap items-center justify-between gap-3">
            <span>Please verify your email address before you add staff or give out tokens.</span>
            <form method="POST" action="{{ route('verification.send') }}">@csrf<button class="font-semibold underline">Resend link</button></form>
        </div>
    @endif
    @if($errors->any())<div class="alert alert-error" role="alert">{{ $errors->first() }}</div>@endif

    <div class="grid gap-4" style="grid-template-columns: repeat(auto-fit, minmax(180px, 1fr))">
        @foreach([
            ['Tokens available', $tokens['available'], 'to give to your people'],
            ['Tokens given out', $tokens['assigned'], $tokens['used'].' used for a programme'],
            ['People', $members->where('status', 'active')->count(), $members->where('status', 'invited')->count().' invited'],
        ] as [$label, $number, $note])
            <div class="card p-6"><p class="m-0 text-[14px] text-acpm-muted">{{ $label }}</p><p class="m-0 font-heading text-[36px] font-semibold leading-[1.2]">{{ $number }}</p><p class="m-0 text-[13px] text-acpm-muted">{{ $note }}</p></div>
        @endforeach
        <div class="card p-6"><p class="m-0 text-[14px] text-acpm-muted">ACPM corporate membership</p>
            <p class="m-0 font-heading text-[24px] font-semibold leading-[1.3] mt-1">{{ $company->membership_status ? (\App\Models\GlueUpMember::STATUSES[$company->membership_status] ?? ucfirst($company->membership_status)) : 'Not a member' }}</p>
            <p class="m-0 text-[13px] text-acpm-muted">{{ $company->membership_type ?: 'You can use tokens without a membership' }}</p></div>
    </div>

    @if($ready)
        @if($requests->isNotEmpty())
            <section class="flex flex-col gap-4">
                <h2 class="h-app">Waiting for your approval</h2>
                @foreach($requests as $m)
                    <div class="card p-5 flex flex-wrap items-center justify-between gap-4 !border-acpm-gold">
                        <div><p class="m-0 font-semibold">{{ $m->display_name }}</p><p class="m-0 text-[14px] text-acpm-muted">{{ $m->email }}</p></div>
                        <form method="POST" action="{{ route('company.staff.update', [$company, $m]) }}" class="flex gap-2">@csrf
                            <button name="action" value="approve" class="btn btn-primary btn-sm">Approve</button>
                            <button name="action" value="decline" class="btn btn-outline btn-sm">Decline</button>
                        </form>
                    </div>
                @endforeach
            </section>
        @endif

        {{-- People and tokens --}}
        <form method="POST" action="{{ route('company.tokens.assign', $company) }}" id="assign" class="flex flex-col gap-4"
              x-data="{ mode: @js(old('mode', 'course')), picked: @js(array_map('intval', old('members', []))), find: '' }">@csrf
            <div class="flex flex-wrap justify-between items-baseline gap-2"><h2 class="h-app">Your people</h2><span class="text-[14px] text-acpm-muted" x-text="picked.length ? picked.length + ' selected' : 'Tick people to give them tokens'"></span></div>
            <div class="overflow-x-auto bg-white border border-acpm-line">
                <table class="table-acpm min-w-[760px]">
                    <thead><tr><th class="w-[44px]"><span class="sr-only">Select</span></th><th>Person</th><th>Status</th><th>Training from your tokens</th><th></th></tr></thead>
                    <tbody>
                        @forelse($members as $m)
                            @php $theirs = $grants[$m->user_id] ?? collect(); $can = $m->user_id && in_array($m->status, ['active', 'invited']); @endphp
                            <tr>
                                <td>@if($can)<input type="checkbox" name="members[]" value="{{ $m->id }}" x-model.number="picked" class="check" aria-label="Select {{ $m->display_name }}">@endif</td>
                                <td><span class="font-semibold block">{{ $m->display_name }}</span><span class="text-[13px] text-acpm-muted">{{ $m->email }}</span></td>
                                <td><span class="text-[14px] {{ $m->status === 'active' ? 'text-acpm-success font-semibold' : 'text-acpm-muted' }}">{{ $m->user_id && $m->user_id === $company->contact_user_id ? 'Main contact' : ($m->can_manage ? 'Manager' : \App\Models\CompanyMember::STATUSES[$m->status]) }}</span></td>
                                <td class="min-w-[260px]">
                                    @forelse($theirs as $g)
                                        @foreach($g->uses as $use)
                                            <p class="m-0 text-[14px]">{{ Str::limit($use->course->title, 48) }} <span class="{{ $use->enrolment->completed_at ? 'text-acpm-success font-semibold' : 'text-acpm-muted' }}">{{ $use->enrolment->completed_at ? '✓ Completed' : (int) $use->enrolment->progress_percent.'%' }}</span></p>
                                        @endforeach
                                        @if(! $g->revoked_at && $g->remaining() > 0)
                                            <p class="m-0 text-[14px] flex flex-wrap gap-x-2"><span>{{ $g->uses_count ? $g->remaining().' left of: ' : '' }}{{ $g->summary }}</span>
                                                <button type="submit" form="take-{{ $g->id }}" class="font-semibold text-acpm-link">Take back</button></p>
                                        @endif
                                    @empty<span class="text-acpm-muted text-[14px]">None yet</span>@endforelse
                                </td>
                                <td class="text-right whitespace-nowrap text-[14px]">
                                    @if(in_array($m->status, ['listed', 'invited']))<button type="submit" form="staff-{{ $m->id }}" name="action" value="invite" class="font-semibold text-acpm-link">{{ $m->status === 'invited' ? 'Send again' : 'Invite' }}</button>@endif
                                    @if($isContact && $m->status === 'active' && $m->user_id !== $company->contact_user_id)<button type="submit" form="staff-{{ $m->id }}" name="action" value="manager" class="font-semibold text-acpm-link ml-3">{{ $m->can_manage ? 'Stop managing' : 'Make manager' }}</button>@endif
                                    @if(! $m->user_id || $m->user_id !== $company->contact_user_id)<button type="submit" form="staff-{{ $m->id }}" name="action" value="remove" onclick="return confirm('Remove this person? Unused tokens come back to you.')" class="font-semibold text-acpm-muted hover:text-acpm-danger ml-3">Remove</button>@endif
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="5" class="text-center text-acpm-muted !py-10">Nobody yet. Add your people below.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            @if($usable->isNotEmpty())
                <div class="card p-7 flex flex-col gap-5">
                    <h3 class="m-0 font-heading text-[22px] font-semibold">Give tokens to the people you ticked</h3>
                    <div class="grid gap-3" style="grid-template-columns: repeat(auto-fit, minmax(230px, 1fr))">
                        @foreach(['course' => ['One specific programme', 'Opens for them straight away. 1 token each.'], 'any' => ['They choose', 'Any programme your tokens cover.'], 'list' => ['They choose from my list', 'Only programmes you tick.']] as $key => [$label, $help])
                            <label class="border-2 p-4 cursor-pointer flex flex-col gap-1" :class="mode === '{{ $key }}' ? 'border-acpm-navy bg-[#EEF3FA]' : 'border-acpm-line'">
                                <span class="flex items-center gap-2.5 font-semibold"><input type="radio" name="mode" value="{{ $key }}" x-model="mode" class="check">{{ $label }}</span><span class="text-[14px] text-acpm-muted">{{ $help }}</span>
                            </label>
                        @endforeach
                    </div>
                    <div x-show="mode === 'course'"><label for="course_id" class="field-label">Programme</label>
                        <select id="course_id" name="course_id" class="field" :disabled="mode !== 'course'"><option value="">Choose a programme</option>@foreach($courses as $c)<option value="{{ $c->id }}" @selected((int) old('course_id') === $c->id)>{{ $c->title }}</option>@endforeach</select></div>
                    <div x-show="mode !== 'course'" x-cloak class="grid sm:grid-cols-[1fr_180px] gap-4">
                        <div><label for="batch_id" class="field-label">Use these tokens</label>
                            <select id="batch_id" name="batch_id" class="field" :disabled="mode === 'course'">@foreach($usable as $b)<option value="{{ $b->id }}" @selected((int) old('batch_id') === $b->id)>{{ $b->available() }} left, for {{ Str::limit($b->coverage_label, 70) }}{{ $b->expires_at ? ', until '.$b->expires_at->format('j M Y') : '' }}</option>@endforeach</select></div>
                        <div><label for="quantity" class="field-label">Tokens each</label><input id="quantity" type="number" name="quantity" min="1" max="100" value="{{ old('quantity', 1) }}" class="field" :disabled="mode === 'course'"></div>
                    </div>
                    <div x-show="mode === 'list'" x-cloak class="flex flex-col gap-2">
                        <label for="find" class="field-label !mb-0">Programmes they may choose from</label>
                        <input id="find" type="search" x-model="find" placeholder="Filter" class="field !min-h-[42px] !py-2">
                        <div class="max-h-[260px] overflow-y-auto border border-acpm-line p-3 flex flex-col gap-2">
                            @foreach($courses as $c)<label class="flex items-start gap-3 text-[15px]" x-show="@js(Str::lower($c->title)).includes(find.toLowerCase())"><input type="checkbox" name="course_ids[]" value="{{ $c->id }}" class="check mt-0.5" :disabled="mode !== 'list'" @checked(in_array($c->id, old('course_ids', [])))>{{ $c->title }}</label>@endforeach
                        </div>
                    </div>
                    <div class="flex flex-wrap items-center gap-4"><button class="btn btn-primary btn-md" :disabled="!picked.length">Give tokens</button><span class="text-[14px] text-acpm-muted">Each person gets an email. One token opens one programme.</span></div>
                </div>
            @endif
        </form>
        @foreach($members as $m)<form method="POST" action="{{ route('company.staff.update', [$company, $m]) }}" id="staff-{{ $m->id }}" class="hidden">@csrf</form>@endforeach
        @foreach($grants->flatten()->whereNull('revoked_at') as $g)<form method="POST" action="{{ route('company.tokens.take-back', [$company, $g]) }}" id="take-{{ $g->id }}" class="hidden" onsubmit="return confirm('Take back the unused tokens?')">@csrf @method('DELETE')</form>@endforeach

        <div class="flex flex-wrap items-start gap-6">
            <form method="POST" action="{{ route('company.staff.add', $company) }}" class="card p-7 flex-[1_1_400px] flex flex-col gap-3">@csrf
                <h2 class="h-app !text-[22px]">Add people</h2>
                <label for="emails" class="text-[14px] text-acpm-muted">One person per line: email, first name, last name. Names are optional. Each person gets an email to accept.</label>
                <textarea id="emails" name="emails" required class="field !min-h-[120px]" placeholder="thandi@company.co.za, Thandi, Mokoena">{{ old('emails') }}</textarea>
                <div><button class="btn btn-primary btn-md">Send invitations</button></div>
            </form>

            @if($products->isNotEmpty())
            <div class="card p-7 flex-[1_1_400px] flex flex-col gap-4">
                <h2 class="h-app !text-[22px]">Get more tokens</h2>
                @foreach($products as $p)
                    <form method="POST" action="{{ route('cart.add', $p) }}" class="flex flex-wrap items-center justify-between gap-3 pb-3 border-b border-acpm-line">@csrf
                        <div class="flex-1 min-w-[180px]"><p class="m-0 font-semibold">{{ $p->name }}</p><p class="m-0 text-[14px] text-acpm-muted">{{ ($n = (int) ($p->token_rules['tokens'] ?? 1)) === 1 ? $p->price_label.' per token' : $n.' tokens · '.$p->price_label }}</p></div>
                        @if($n === 1)<input type="number" name="quantity" min="1" max="500" value="1" required class="field !min-h-[42px] !w-[90px] !py-2" aria-label="How many tokens?">@endif
                        <button class="btn btn-primary btn-sm">Add to cart</button>
                    </form>
                @endforeach
            </div>
            @endif
            <form method="POST" action="{{ route('company.quote', $company) }}" class="card p-7 flex-[1_1_400px] flex flex-col gap-3">@csrf
                <h2 class="h-app !text-[22px]">Ask for a quotation</h2>
                <label for="tokens" class="field-label !mb-0">How many tokens?</label><input id="tokens" type="number" name="tokens" min="1" max="10000" required class="field !w-[160px]">
                <label for="message" class="field-label !mb-0">Anything we should know? <span class="font-normal text-acpm-muted">(optional)</span></label><textarea id="message" name="message" class="field !min-h-[80px]"></textarea>
                <div><button class="btn btn-outline btn-md">Send request</button></div>
            </form>
        </div>

        @if($batches->isNotEmpty())
            <section class="flex flex-col gap-4">
                <h2 class="h-app">Your tokens</h2>
                <div class="overflow-x-auto bg-white border border-acpm-line"><table class="table-acpm min-w-[640px]">
                    <thead><tr><th>Added</th><th>For</th><th>Tokens</th><th>Available</th><th>Use before</th></tr></thead>
                    <tbody>@foreach($batches as $b)<tr><td>{{ $b->created_at->format('j M Y') }}</td><td>{{ ucfirst($b->coverage_label) }}</td><td>{{ $b->quantity }}</td><td class="font-semibold">{{ $b->voided_at ? 'Cancelled' : $b->available() }}</td><td>{{ $b->expires_at?->format('j M Y') ?? 'No end date' }}</td></tr>@endforeach</tbody>
                </table></div>
            </section>
        @endif
    @endif
</x-layout.account>
