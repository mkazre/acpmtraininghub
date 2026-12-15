<x-layout.auth title="Log in with Glue Up" heading="Log in with Glue Up" intro="Use the email address and password of your ACPM Glue Up account. If you are new to the Training Hub, we will create your account.">
    <form method="POST" action="{{ route('glueup.login') }}" class="flex flex-col gap-5">
        @csrf
        <div>
            <label for="email" class="field-label">Glue Up email address</label>
            <input id="email" type="email" name="email" value="{{ old('email') }}" required autofocus autocomplete="username" class="field">
            @error('email')<p class="field-error">{{ $message }}</p>@enderror
        </div>
        <div>
            <label for="password" class="field-label">Glue Up password</label>
            <input id="password" type="password" name="password" required autocomplete="current-password" class="field">
            @error('password')<p class="field-error">{{ $message }}</p>@enderror
        </div>
        <button class="btn btn-primary w-full">Log in with Glue Up</button>
        <p class="m-0 text-[13px] text-acpm-muted">We send your password securely to Glue Up and do not store it. By continuing, you agree to the <a href="{{ url('/terms-and-conditions') }}" target="_blank" class="underline">terms of use</a> and the <a href="{{ url('/privacy-policy') }}" target="_blank" class="underline">privacy policy</a>.</p>
        <p class="m-0 text-center text-[15px]"><a href="{{ route('login') }}" class="font-semibold">Use my Training Hub password instead</a></p>
    </form>
</x-layout.auth>
