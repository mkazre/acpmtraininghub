<x-layout.auth title="Log in" heading="Welcome back" intro="Log in to continue your learning and access your certificates.">
    <form method="POST" action="{{ route('login') }}" class="flex flex-col gap-5" x-data="{ show: false }">
        @csrf
        <div>
            <label for="email" class="field-label">Email address</label>
            <input id="email" type="email" name="email" value="{{ old('email') }}" required autofocus autocomplete="username" class="field">
            @error('email')<p class="field-error">{{ $message }}</p>@enderror
        </div>
        <div>
            <div class="flex justify-between items-baseline"><label for="password" class="field-label">Password</label><a href="{{ route('password.request') }}" class="text-[14px] font-semibold">Forgot password?</a></div>
            <div class="relative">
                <input id="password" :type="show ? 'text' : 'password'" name="password" required autocomplete="current-password" class="field pr-20">
                <button type="button" @click="show=!show" class="absolute right-3 top-1/2 -translate-y-1/2 text-[13px] font-semibold text-acpm-muted" x-text="show ? 'Hide' : 'Show'"></button>
            </div>
        </div>
        <label class="flex items-center gap-2.5 text-[15px]"><input type="checkbox" name="remember" class="check"> Keep me signed in</label>
        <button class="btn btn-primary w-full">Log in</button>
        @if(setting('glueup_sign_in', false))<a href="{{ route('glueup.login') }}" class="btn btn-outline w-full">Log in with Glue Up</a>@endif
        <p class="m-0 text-center text-[15px] text-acpm-muted">New to the Training Hub? <a href="{{ route('register') }}" class="font-semibold">Create an account</a></p>
        <p class="m-0 text-center text-[13px] text-acpm-muted">Existing acpmtraininghub.com members can log in with their current email and password.</p>
    </form>
</x-layout.auth>
