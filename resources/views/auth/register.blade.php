@php $type = old('type', $type); @endphp
<x-layout.auth title="Create an account" heading="Create your account" intro="Are you signing up for yourself or for a company?">
    <form method="POST" action="{{ route('register.check') }}" class="flex flex-col gap-6" x-data="{ type: @js($type) }">
        @csrf
        <fieldset class="m-0 p-0 border-0 grid sm:grid-cols-2 gap-4">
            <legend class="sr-only">Type of account</legend>
            @foreach([
                'individual' => ['Individual', 'For your own learning, CPD record and certificates. Your company can link you later.'],
                'corporate' => ['Corporate', 'For a company that wants to train its people. You add staff and give them tokens for programmes.'],
            ] as $key => [$label, $help])
                <label class="border-2 p-5 flex flex-col gap-2 cursor-pointer" :class="type === '{{ $key }}' ? 'border-acpm-navy bg-[#EEF3FA]' : 'border-acpm-line'">
                    <span class="flex items-center gap-3 font-heading text-[21px] font-semibold"><input type="radio" name="type" value="{{ $key }}" x-model="type" class="check" @checked($type === $key)>{{ $label }}</span>
                    <span class="text-[14px] text-acpm-muted">{{ $help }}</span>
                </label>
            @endforeach
        </fieldset>
        <div>
            <label for="email" class="field-label" x-text="type === 'corporate' ? 'Your work email address' : 'Email address'">Email address</label>
            <input id="email" type="email" name="email" value="{{ old('email') }}" required autocomplete="email" class="field">
            <p class="field-help">If you are an ACPM member, or have dealt with us before, use the address we know you by. We check whether you are already on our system, so you do not end up with two accounts.</p>
            @error('email')<p class="field-error">{{ $message }}</p>@enderror
        </div>
        <button class="btn btn-primary w-full">Continue</button>
        <p class="m-0 text-center text-[15px] text-acpm-muted">Already have an account? <a href="{{ route('login') }}" class="font-semibold">Log in</a></p>
    </form>
</x-layout.auth>
