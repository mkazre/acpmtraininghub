<x-layout.account title="Profile" heading="Edit profile" eyebrow="My account">
    <div class="flex flex-wrap gap-8 items-start">
        <form method="POST" action="{{ route('account.profile.update') }}" enctype="multipart/form-data" class="flex-[999_1_560px] min-w-0 card p-8 grid sm:grid-cols-2 gap-5">
            @csrf @method('PUT')
            <h2 class="sm:col-span-2 h-app !text-[22px]">Personal details</h2>
            <div class="sm:col-span-2 flex items-center gap-5">
                @if($user->avatar)<img src="{{ media_url($user->avatar) }}" alt="" class="w-16 h-16 rounded-full object-cover">@else<span class="w-16 h-16 rounded-full bg-acpm-navy text-white flex items-center justify-center font-heading font-semibold text-[22px]">{{ $user->initials }}</span>@endif
                <label class="min-w-0 text-[14px]"><span class="field-label">Profile photo</span><input type="file" name="avatar" accept="image/*" class="w-full text-[14px]"></label>
            </div>
            @foreach([['first_name', 'First name', 'text', true], ['last_name', 'Last name', 'text', true], ['email', 'Email address', 'email', true], ['phone', 'Phone', 'tel', false], ['company', 'Company / employer', 'text', false]] as [$f, $label, $type, $req])
                <div class="{{ $f === 'email' ? 'sm:col-span-2' : '' }}">
                    <label for="{{ $f }}" class="field-label">{{ $label }}</label>
                    <input id="{{ $f }}" name="{{ $f }}" type="{{ $type }}" value="{{ old($f, $user->$f) }}" class="field" @required($req)>
                    @error($f)<p class="field-error">{{ $message }}</p>@enderror
                </div>
            @endforeach
            <h2 class="sm:col-span-2 h-app !text-[22px] pt-4">Professional registration</h2>
            @if($member = $user->memberRecord)
                <div class="sm:col-span-2 border border-acpm-line p-5 flex flex-wrap items-start justify-between gap-4">
                    <div>
                        <p class="m-0 text-[14px] text-acpm-muted">ACPM membership</p>
                        <p class="m-0 mt-1 font-heading text-[20px] font-semibold leading-snug">{{ $member->membership_type ?: $member->membership_class ?: 'ACPM member' }}</p>
                        <p class="m-0 mt-1 text-[15px]">{{ implode(' · ', array_filter([$member->member_no ? 'Member no. '.$member->member_no : null, $member->member_since ? 'Since '.$member->member_since->format('j F Y') : null, $member->expires_at ? ($member->status === 'active' ? 'Valid until ' : 'Expired on ').$member->expires_at->format('j F Y') : null])) }}</p>
                        <p class="m-0 mt-2 text-[14px] flex flex-wrap gap-x-5 gap-y-1">
                            @if($member->certificate_url)<a href="{{ $member->certificate_url }}" target="_blank" rel="noopener" class="font-semibold">Membership certificate</a>@endif
                            @if($member->status !== 'active')<a href="{{ route('membership.renew') }}" target="_blank" rel="noopener" class="font-semibold">Renew my membership</a>@endif
                        </p>
                    </div>
                    <span class="chip {{ ['active' => 'chip-success', 'due' => 'chip-warn'][$member->status] ?? 'chip-danger' }}">{{ \App\Models\GlueUpMember::STATUSES[$member->status] }}</span>
                </div>
            @else
            <div>
                <label for="membership_grade" class="field-label">Membership grade</label>
                <select id="membership_grade" name="membership_grade" class="field">
                    <option value="">Not a member</option>
                    @foreach((array) setting('membership_grades', ['Student', 'Candidate', 'Associate', 'Member', 'Fellow']) as $g)<option @selected(old('membership_grade', $user->membership_grade) === $g)>{{ $g }}</option>@endforeach
                </select>
            </div>
            <div><label for="member_no" class="field-label">Member no.</label><input id="member_no" name="member_no" value="{{ old('member_no', $user->member_no) }}" class="field"></div>
            @endif
            @php $idOnRegister = (bool) ($user->memberRecord && \App\Support\IdNumber::read($user->memberRecord)); $idMasked = \App\Support\IdNumber::mask($user->idNumber()); @endphp
            <div class="sm:col-span-2" x-data="{ id: null, failed: false }">
                <label for="id_number" class="field-label">ID or passport number</label>
                @if($idMasked)
                    <div class="flex flex-wrap items-center gap-3 !min-h-[44px]">
                        <span class="font-mono text-[17px]" x-text="id ?? @js($idMasked)">{{ $idMasked }}</span>
                        <button type="button" class="font-semibold underline text-[14px]" x-text="id ? 'Hide' : 'Show'" @click="id ? id = null : fetch('{{ route('account.id-number') }}', { headers: { Accept: 'application/json' } }).then(r => r.ok ? r.json() : Promise.reject()).then(d => { id = d.id_number; failed = false }).catch(() => failed = true)">Show</button>
                        <span x-show="failed" x-cloak class="text-[14px] text-acpm-danger">This did not work. Please reload the page.</span>
                    </div>
                @endif
                @if($idOnRegister)
                    <p class="m-0 text-[13px] text-acpm-muted">From your ACPM membership. Is it wrong? Please contact {{ setting('contact_email', 'admin@acpm.co.za') }}.</p>
                @else
                    <input id="id_number" name="id_number" value="{{ old('id_number') }}" autocomplete="off" class="field" placeholder="{{ $idMasked ? 'Enter a new number to change it' : '' }}">
                    @error('id_number')<p class="field-error">{{ $message }}</p>@enderror
                    <p class="m-0 mt-1 text-[13px] text-acpm-muted">Optional. Stored encrypted, and only used where ACPM needs it on a certificate or CPD record.</p>
                @endif
            </div>
            <div>
                <label for="council" class="field-label">Registration council</label>
                <select id="council" name="council" class="field">
                    <option value="">Select…</option>
                    @foreach((array) setting('councils', ['SACPCMP', 'SACAP', 'ECSA', 'SACQSP', 'SACPVP', 'SACLAP', 'Other']) as $c)<option @selected(old('council', $user->council) === $c)>{{ $c }}</option>@endforeach
                </select>
            </div>
            <div><label for="council_reg_no" class="field-label">Registration no.</label><input id="council_reg_no" name="council_reg_no" value="{{ old('council_reg_no', $user->council_reg_no) }}" class="field"></div>
            <div id="cpd">
                <label for="cpd_target" class="field-label">Personal CPD target per cycle</label>
                <input id="cpd_target" type="number" min="1" name="cpd_target" value="{{ old('cpd_target', $user->cpd_target) }}" placeholder="{{ setting('cpd_target', 25) }} (default)" class="field">
            </div>
            <div class="sm:col-span-2 flex flex-col gap-3 pt-2">
                <label class="flex items-center gap-3 text-[15px]"><input type="checkbox" name="marketing_opt_in" value="1" class="check" @checked($user->marketing_opt_in)> Email me about new programmes and events</label>
            </div>
            <div class="sm:col-span-2"><button class="btn btn-primary btn-md">Save changes</button></div>
        </form>

        <div class="flex-[1_1_320px] lg:max-w-[380px] flex flex-col gap-4">
            @php
                // forms learners fill in once, such as the CPD registration form
                $myForms = \App\Models\FormDefinition::where('is_active', true)->whereHas('submissions', fn ($q) => $q->where('user_id', auth()->id()))->get()
                    ->filter(fn ($f) => \App\Support\FormEngine::setting($f, 'remember'));
            @endphp
            @if($myForms->isNotEmpty())
                <div class="card p-7 flex flex-col gap-3">
                    <h2 class="h-app !text-[20px]">My registration details</h2>
                    @foreach($myForms as $f)
                        <div class="flex justify-between items-center gap-3 border-t border-acpm-line pt-3">
                            <span class="text-[15px]">{{ $f->name }}<br><span class="text-acpm-muted text-[13px]">Updated {{ \App\Support\FormEngine::latest($f, auth()->user())?->created_at?->format('j M Y') }}</span></span>
                            <a href="{{ route('forms.show', $f->slug) }}" class="btn btn-outline btn-sm">Update</a>
                        </div>
                    @endforeach
                </div>
            @endif
            <form method="POST" action="{{ route('account.password') }}" class="card p-7 flex flex-col gap-4">
                @csrf @method('PUT')
                <h2 class="h-app !text-[20px]">Change password</h2>
                <div><label class="field-label" for="current_password">Current password</label><input id="current_password" type="password" name="current_password" class="field" required>@error('current_password')<p class="field-error">{{ $message }}</p>@enderror</div>
                <div><label class="field-label" for="password">New password</label><input id="password" type="password" name="password" class="field" required>@error('password')<p class="field-error">{{ $message }}</p>@enderror</div>
                <div><label class="field-label" for="password_confirmation">Confirm new password</label><input id="password_confirmation" type="password" name="password_confirmation" class="field" required></div>
                <button class="btn btn-outline btn-sm">Update password</button>
            </form>
            <div class="card p-7 flex flex-col gap-3" x-data="{ copied: false }">
                <h2 class="h-app !text-[20px]">Calendar feed</h2>
                <p class="m-0 text-[14px] text-acpm-muted">Subscribe in Outlook, Google or Apple Calendar to see every live session for your programmes automatically.</p>
                <input readonly value="{{ $icalUrl }}" class="field !text-[13px] font-mono" @click="$el.select()">
                <button type="button" class="btn btn-outline btn-sm" @click="navigator.clipboard.writeText(@js($icalUrl)); copied=true; setTimeout(()=>copied=false,1500)" x-text="copied ? 'Copied ✓' : 'Copy link'"></button>
            </div>
            <a href="{{ route('account.privacy') }}" class="card card-hover p-6 flex items-center justify-between no-underline text-acpm-ink hover:text-acpm-ink">
                <span><span class="block font-semibold">Privacy &amp; your data</span><span class="text-[14px] text-acpm-muted">Download or delete your data (POPIA)</span></span><span class="text-acpm-link font-semibold">→</span>
            </a>
        </div>
    </div>
</x-layout.account>
