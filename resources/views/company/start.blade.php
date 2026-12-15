<x-layout.account title="My company" heading="My company" eyebrow="Corporate accounts">
    @foreach($memberships as $m)
        <div class="card p-7 flex flex-wrap items-center justify-between gap-4">
            <div>
                <p class="m-0 font-heading text-[22px] font-semibold">{{ $m->company->name }}</p>
                <p class="m-0 text-[15px] text-acpm-muted">{{ match($m->status) {
                    'active' => 'You are linked to this company. Tokens it gives you appear under My access.',
                    'invited' => 'This company added you. If you accept, it can see your progress and certificates for training it pays for.',
                    'requested' => auth()->user()->hasVerifiedEmail() ? 'We asked the main contact to approve you. You will get an email when they decide.' : 'Please verify your email address. We will then ask the main contact to approve you.',
                    default => 'The company did not approve your request.',
                } }}</p>
            </div>
            @if($m->status !== 'declined')
                <form method="POST" action="{{ route('company.respond', $m) }}" class="flex flex-wrap gap-2">@csrf
                    @if($m->status === 'invited')<button name="answer" value="accept" class="btn btn-primary btn-sm">Accept</button>@endif
                    <button name="answer" value="leave" class="btn btn-outline btn-sm" @if($m->status === 'active') onclick="return confirm('Leave {{ addslashes($m->company->name) }}? Unused tokens go back to the company.')" @endif>{{ $m->status === 'active' ? 'Leave' : ($m->status === 'invited' ? 'Decline' : 'Cancel request') }}</button>
                </form>
            @endif
        </div>
    @endforeach

    <div class="flex flex-wrap items-start gap-6">
        <form method="POST" action="{{ route('company.join') }}" class="card p-8 flex-[1_1_360px] flex flex-col gap-5">@csrf
            <div><h2 class="h-app !text-[24px]">Join your company</h2><p class="m-0 mt-1 text-acpm-muted text-[15px]">Your company already has a corporate account.</p></div>
            <x-company-search required help="The main contact gets an email to approve you. The company can then see your progress and certificates for training it pays for." />
            <div><button class="btn btn-primary btn-md">Ask to join</button></div>
        </form>
        <form method="POST" action="{{ route('company.store') }}" class="card p-8 flex-[1.4_1_420px] grid sm:grid-cols-2 gap-5">@csrf
            <div class="sm:col-span-2"><h2 class="h-app !text-[24px]">Open a corporate account</h2><p class="m-0 mt-1 text-acpm-muted text-[15px]">You become the main contact. Opening an account is free; you only pay for tokens.</p></div>
            <x-similar-companies />
            <x-company-fields :value="old('name')" />
            <label class="sm:col-span-2 flex items-start gap-3 text-[15px]"><input type="checkbox" name="authorised" value="1" class="check mt-0.5" @checked(old('authorised'))> <span>I may open an account for this company, and will only add people who work for it.</span></label>
            @error('authorised')<p class="sm:col-span-2 field-error !mt-0">{{ $message }}</p>@enderror
            <div class="sm:col-span-2"><button class="btn btn-primary btn-md">Open corporate account</button></div>
        </form>
    </div>
</x-layout.account>
