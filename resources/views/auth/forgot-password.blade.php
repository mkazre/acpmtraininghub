<x-layout.auth title="Reset your password" heading="Forgot your password?" intro="Enter your email address and we will send you a link to choose a new password.">
    <form method="POST" action="{{ route('password.email') }}" class="flex flex-col gap-5">
        @csrf
        <div>
            <label for="email" class="field-label">Email address</label>
            <input id="email" type="email" name="email" value="{{ old('email') }}" required autofocus class="field">
            @error('email')<p class="field-error">{{ $message }}</p>@enderror
        </div>
        <button class="btn btn-primary w-full">Email reset link</button>
        <p class="m-0 text-center text-[15px]"><a href="{{ route('login') }}" class="font-semibold">← Back to log in</a></p>
    </form>
</x-layout.auth>
