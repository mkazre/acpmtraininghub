<x-layout.auth title="Verify your email" heading="Check your inbox" intro="We sent a verification link to {{ auth()->user()->email }}. Click it to confirm your email address.">
    <form method="POST" action="{{ route('verification.send') }}" class="flex flex-col gap-4">
        @csrf
        <button class="btn btn-primary w-full">Resend verification email</button>
        <a href="{{ route('my-learning') }}" class="btn btn-outline w-full">Continue to My learning</a>
    </form>
</x-layout.auth>
