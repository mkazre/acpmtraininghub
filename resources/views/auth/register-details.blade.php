@php $corporate = old('type', $type) === 'corporate'; @endphp
<x-layout.auth title="Create an account" :heading="$corporate ? 'Open a corporate account' : 'Create your account'"
    :intro="$corporate ? 'You will be the main contact: you add staff, approve them and give out tokens.' : 'Register free to enrol in programmes, track your CPD and receive verifiable certificates.'">
    <form method="POST" action="{{ route('register') }}" class="grid sm:grid-cols-2 gap-5">
        @csrf
        <input type="hidden" name="type" value="{{ $corporate ? 'corporate' : 'individual' }}">

        @if($corporate)
            <h2 class="sm:col-span-2 h-app !text-[22px]">Your company</h2>
            <x-similar-companies />
            <x-company-fields name="company_name" phone="company_phone" :value="old('company_name')" />
            <h2 class="sm:col-span-2 h-app !text-[22px] pt-3">Your details</h2>
        @endif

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
            <div class="flex justify-between items-baseline"><label for="email" class="field-label">Email address</label><a href="{{ route('register', ['type' => $corporate ? 'corporate' : null]) }}" class="text-[14px] font-semibold">Change</a></div>
            <input id="email" type="email" name="email" value="{{ $email }}" readonly class="field !bg-acpm-surface">
            @error('email')<p class="field-error">{{ $message }}</p>@enderror
        </div>
        <div class="sm:col-span-2">
            <label for="phone" class="field-label">Phone number <span class="font-normal text-acpm-muted">(optional)</span></label>
            <input id="phone" type="tel" name="phone" value="{{ old('phone') }}" autocomplete="tel" class="field">
        </div>
        @unless($corporate)
            <x-company-search help="Choose your company if it has a corporate account. Its main contact has to approve you first. The company can then see your progress and certificates for training it pays for." />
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
        @endunless
        <x-new-password />
        <div class="sm:col-span-2 flex flex-col gap-3">
            @if($corporate)
                <label class="flex items-start gap-3 text-[15px]"><input type="checkbox" name="authorised" value="1" class="check mt-0.5" @checked(old('authorised'))> <span>I may open an account for this company, and will only add people who work for it.</span></label>
                @error('authorised')<p class="field-error !mt-0">{{ $message }}</p>@enderror
            @endif
            <x-signup-consent />
        </div>
        <div class="sm:col-span-2 flex flex-col gap-4">
            <button class="btn btn-primary w-full">{{ $corporate ? 'Open corporate account' : 'Create account' }}</button>
            <p class="m-0 text-center text-[15px] text-acpm-muted">Already have an account? <a href="{{ route('login') }}" class="font-semibold">Log in</a></p>
        </div>
    </form>
</x-layout.auth>
