<x-layout.auth title="We already know you" heading="Good news, we already have you" :intro="'There is already a record for '.$email.', so there is no need to sign up again.'">
    @if(session('sent'))
        <div class="alert alert-success"><p class="m-0 font-semibold">Please check your inbox</p><p class="m-0 mt-1 text-acpm-ink">We have sent a link to {{ $email }}. It works for 60 minutes. Look in your spam folder if you do not see it.</p></div>
    @else
        <div class="flex flex-col gap-4">
            <p class="m-0">This can be an account you made earlier, your ACPM membership, or a record your company created for you. We will email you a link to see your details, choose a new password and log in.</p>
            <p class="m-0 text-[14px] text-acpm-muted">To protect your personal information, we only show your details to the owner of this email address.</p>
        </div>
        <form method="POST" action="{{ route('register.found') }}">@csrf<button class="btn btn-primary w-full">Yes, that is me. Email me the link</button></form>
    @endif
    <a href="{{ route('login') }}" class="btn btn-outline w-full">I know my password. Log in</a>
    @if(setting('glueup_sign_in', false))<a href="{{ route('glueup.login') }}" class="btn btn-outline w-full">Log in with Glue Up</a>@endif
    <p class="m-0 text-center text-[15px] text-acpm-muted">
        <a href="{{ route('register', ['type' => $type]) }}" class="font-semibold">Use another email address</a><br>
        No longer have access to this address? Contact <a href="mailto:{{ setting('contact_email', 'admin@acpm.co.za') }}">{{ setting('contact_email', 'admin@acpm.co.za') }}</a>.
    </p>
</x-layout.auth>
