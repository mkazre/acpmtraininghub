<x-layout.app :title="'Verify certificate '.$number" noindex>
    <section class="bg-acpm-navy text-white">
        <div class="container-site py-14 flex flex-col gap-3">
            <x-breadcrumb dark :items="[['Verify a certificate', route('certificates.lookup')], [$number, null]]" />
            <h1 class="m-0 font-heading font-semibold text-[clamp(32px,4vw,44px)] leading-tight">Certificate verification</h1>
            <p class="m-0 text-acpm-on-navy">Official verification service of the ACPM Training Hub, secured by PrivySeal.</p>
        </div>
    </section>
    <section class="container-site -mt-8 pb-24">
        <div class="max-w-[760px] mx-auto bg-white border border-acpm-line shadow-[0_24px_48px_rgba(18,38,63,.12)]">
            @if($certificate && $certificate->isValid())
                <div class="p-6 bg-acpm-success-tint border-b border-[#A7D7B8] flex items-center gap-4">
                    <span class="w-12 h-12 rounded-full bg-acpm-success text-white flex items-center justify-center shrink-0"><svg width="26" height="26" viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="2.2"><path d="M4 10.5 8 14.5 16 5.5"/></svg></span>
                    <div><p class="m-0 font-heading text-[22px] font-semibold text-acpm-success">Valid certificate</p><p class="m-0 text-[14px] text-acpm-ink">This certificate was issued by the ACPM Training Hub and has not been revoked.</p></div>
                </div>
                <dl class="m-0 p-8 grid sm:grid-cols-2 gap-x-8 gap-y-6">
                    <div class="sm:col-span-2"><dt class="eyebrow">Awarded to</dt><dd class="m-0 font-heading text-[30px] font-semibold">{{ $certificate->recipient_name }}</dd></div>
                    <div class="sm:col-span-2"><dt class="eyebrow">Programme</dt><dd class="m-0 text-[19px] font-semibold">{{ $certificate->course_title }}</dd></div>
                    <div><dt class="eyebrow">Completed</dt><dd class="m-0 font-semibold">{{ $certificate->issued_at->format('j F Y') }}</dd></div>
                    <div><dt class="eyebrow">CPD credits</dt><dd class="m-0 font-semibold">{{ rtrim(rtrim(number_format($certificate->cpd_credits, 2), '0'), '.') }}</dd></div>
                    <div><dt class="eyebrow">Certificate number</dt><dd class="m-0 font-semibold font-mono">{{ $certificate->number }}</dd></div>
                    <div><dt class="eyebrow">Secured by</dt><dd class="m-0 font-semibold">PrivySeal{{ $certificate->privyseal_id ? ' · '.$certificate->privyseal_id : '' }}</dd></div>
                    @if($certificate->course?->facilitator)<div class="sm:col-span-2"><dt class="eyebrow">Facilitator</dt><dd class="m-0 font-semibold">{{ $certificate->course->facilitator->name }}</dd></div>@endif
                </dl>
            @elseif($certificate)
                <div class="p-8 bg-acpm-danger-tint flex items-center gap-4">
                    <span class="w-12 h-12 rounded-full bg-acpm-danger text-white flex items-center justify-center shrink-0 text-[24px] font-bold">!</span>
                    <div><p class="m-0 font-heading text-[22px] font-semibold text-acpm-danger">Certificate revoked</p><p class="m-0 text-[15px]">Certificate {{ $certificate->number }} was revoked on {{ $certificate->revoked_at->format('j F Y') }} and is no longer valid.</p></div>
                </div>
            @else
                <div class="p-8 flex flex-col gap-4">
                    <p class="m-0 font-heading text-[24px] font-semibold">No certificate found</p>
                    <p class="m-0 text-acpm-muted">We could not find a certificate with number <strong class="text-acpm-ink font-mono">{{ $number }}</strong>. Check the number and try again, or contact {{ setting('contact_email', 'admin@acpm.co.za') }}.</p>
                    <form action="{{ route('certificates.lookup') }}" class="flex gap-2"><input name="number" class="field uppercase font-mono" placeholder="ACPM-2026-XXXXXX" required><button class="btn btn-primary btn-md">Verify</button></form>
                </div>
            @endif
        </div>
    </section>
</x-layout.app>
