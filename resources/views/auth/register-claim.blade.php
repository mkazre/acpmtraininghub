@if(! $token)
<x-layout.auth title="Link expired" heading="This link no longer works" intro="It has expired or was already used. You can ask for a new one by entering your email address again.">
    <a href="{{ route('register') }}" class="btn btn-primary w-full">Get a new link</a>
    <a href="{{ route('login') }}" class="btn btn-outline w-full">Log in</a>
</x-layout.auth>
@else
<x-layout.auth title="Check your details" heading="Is this you?" intro="This is what we have on record for your email address. Correct your name if needed, choose a password, and you are in.">
    <dl class="m-0 border border-acpm-line divide-y divide-acpm-line text-[15px]">
        @foreach(array_filter([
            'Email' => $email,
            'Account' => $user?->last_login_at ? 'You already have an account. Your programmes and certificates are kept.' : ($user ? 'An account was prepared for you.' : null),
            'ACPM membership' => $membership ? ($membership['type'] ?: 'Member').' · '.($membership['active'] ? 'Active' : 'Lapsed') : null,
            'Main contact for' => $contact->pluck('name')->implode(', ') ?: null,
            'Company' => $staff->pluck('company.name')->diff($contact->pluck('name'))->implode(', ') ?: null,
        ]) as $label => $value)
            <div class="flex flex-wrap gap-x-4 px-4 py-3"><dt class="w-[140px] text-acpm-muted">{{ $label }}</dt><dd class="m-0 flex-1 min-w-[180px] font-semibold">{{ $value }}</dd></div>
        @endforeach
    </dl>
    @if($invited = $staff->whereIn('status', ['invited', 'listed'])->pluck('company.name')->implode(' and '))
        <p class="m-0 text-[14px] text-acpm-muted">By continuing you accept the invitation from {{ $invited }} to its corporate account, and agree that the company can see your progress and certificates for training it pays for.</p>
    @endif
    <form method="POST" action="{{ route('register.claim', $token) }}" class="grid sm:grid-cols-2 gap-5">
        @csrf
        <div>
            <label for="first_name" class="field-label">First name</label>
            <input id="first_name" name="first_name" value="{{ old('first_name', $first_name) }}" required autocomplete="given-name" class="field">
            @error('first_name')<p class="field-error">{{ $message }}</p>@enderror
        </div>
        <div>
            <label for="last_name" class="field-label">Last name</label>
            <input id="last_name" name="last_name" value="{{ old('last_name', $last_name) }}" required autocomplete="family-name" class="field">
            @error('last_name')<p class="field-error">{{ $message }}</p>@enderror
        </div>
        <x-new-password />
        <div class="sm:col-span-2 flex flex-col gap-3"><x-signup-consent :marketing="(bool) $user?->marketing_opt_in" /></div>
        <button class="btn btn-primary w-full sm:col-span-2">Yes, this is me. Log me in</button>
    </form>
    <p class="m-0 text-[14px] text-acpm-muted">Not you, or something is wrong? Close this page and contact <a href="mailto:{{ setting('contact_email', 'admin@acpm.co.za') }}">{{ setting('contact_email', 'admin@acpm.co.za') }}</a>.</p>
</x-layout.auth>
@endif
