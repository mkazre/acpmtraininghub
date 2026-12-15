<x-layout.auth title="Create an account" heading="Create your account" intro="Register free to enrol in programmes, track your CPD and receive verifiable certificates.">
    <form method="POST" action="{{ route('register') }}" class="grid sm:grid-cols-2 gap-5">
        @csrf
        <div>
            <label for="first_name" class="field-label">First name</label>
            <input id="first_name" name="first_name" value="{{ old('first_name') }}" required autocomplete="given-name" class="field">
            @error('first_name')<p class="field-error">{{ $message }}</p>@enderror
        </div>
        <div>
            <label for="last_name" class="field-label">Last name</label>
            <input id="last_name" name="last_name" value="{{ old('last_name') }}" required autocomplete="family-name" class="field">
            @error('last_name')<p class="field-error">{{ $message }}</p>@enderror
        </div>
        <div class="sm:col-span-2">
            <label for="email" class="field-label">Email address</label>
            <input id="email" type="email" name="email" value="{{ old('email') }}" required autocomplete="email" class="field">
            @error('email')<p class="field-error">{{ $message }}</p>@enderror
        </div>
        <div>
            <label for="membership_grade" class="field-label">ACPM membership grade <span class="font-normal text-acpm-muted">(optional)</span></label>
            <select id="membership_grade" name="membership_grade" class="field">
                <option value="">Not a member</option>
                @foreach((array) setting('membership_grades', ['Student', 'Candidate', 'Associate', 'Member', 'Fellow']) as $g)<option @selected(old('membership_grade') === $g)>{{ $g }}</option>@endforeach
            </select>
        </div>
        <div>
            <label for="member_no" class="field-label">Member number <span class="font-normal text-acpm-muted">(optional)</span></label>
            <input id="member_no" name="member_no" value="{{ old('member_no') }}" class="field">
        </div>
        <div>
            <label for="password" class="field-label">Password</label>
            <input id="password" type="password" name="password" required autocomplete="new-password" class="field">
            <p class="field-help">At least 8 characters with letters and numbers.</p>
            @error('password')<p class="field-error">{{ $message }}</p>@enderror
        </div>
        <div>
            <label for="password_confirmation" class="field-label">Confirm password</label>
            <input id="password_confirmation" type="password" name="password_confirmation" required autocomplete="new-password" class="field">
        </div>
        <div class="sm:col-span-2 flex flex-col gap-3">
            <label class="flex items-start gap-3 text-[15px]"><input type="checkbox" name="terms" value="1" class="check mt-0.5" @checked(old('terms'))> <span>I agree to the <a href="{{ url('/terms-and-conditions') }}" target="_blank" class="underline">terms of use</a> and the <a href="{{ url('/privacy-policy') }}" target="_blank" class="underline">privacy policy</a>, and consent to ACPM processing my information in line with POPIA.</span></label>
            @error('terms')<p class="field-error !mt-0">{{ $message }}</p>@enderror
            <label class="flex items-start gap-3 text-[15px]"><input type="checkbox" name="marketing_opt_in" value="1" class="check mt-0.5" @checked(old('marketing_opt_in'))> <span>Email me about new programmes and events (optional).</span></label>
        </div>
        <div class="sm:col-span-2 flex flex-col gap-4">
            <button class="btn btn-primary w-full">Create account</button>
            <p class="m-0 text-center text-[15px] text-acpm-muted">Already have an account? <a href="{{ route('login') }}" class="font-semibold">Log in</a></p>
        </div>
    </form>
</x-layout.auth>
