<x-layout.app title="Verify a certificate">
    <section class="bg-acpm-navy text-white">
        <div class="container-site py-16 flex flex-col gap-4 max-w-[860px]">
            <x-breadcrumb dark :items="[['Verify a certificate', null]]" />
            <h1 class="m-0 font-heading font-semibold text-[clamp(34px,4.4vw,48px)] leading-tight">Verify an ACPM certificate</h1>
            <p class="m-0 text-acpm-on-navy text-[18px] max-w-[620px]">Councils, employers and clients can confirm that a certificate is genuine. Enter the certificate number printed on the certificate, or scan its QR code.</p>
            <form action="{{ route('certificates.lookup') }}" class="flex flex-wrap gap-3 pt-4">
                <label class="sr-only" for="number">Certificate number</label>
                <input id="number" name="number" class="field !h-[56px] flex-1 min-w-[260px] uppercase font-mono text-[18px]" placeholder="ACPM-2026-XXXXXX" required autofocus>
                <button class="btn btn-gold">Verify certificate</button>
            </form>
        </div>
    </section>
    <section class="container-site py-16 grid gap-8" style="grid-template-columns: repeat(auto-fit, minmax(240px, 1fr))">
        @foreach([['Tamper-evident', 'Every certificate is sealed with PrivySeal, so any alteration is detectable.'], ['Instantly checkable', 'The QR code on each certificate links straight to its verification record.'], ['Always current', 'Revoked certificates are flagged immediately on this page.']] as [$t, $d])
            <div class="flex flex-col gap-2 border-t-2 border-acpm-ink pt-6"><h2 class="m-0 text-[19px] font-body font-bold">{{ $t }}</h2><p class="m-0 text-acpm-muted">{{ $d }}</p></div>
        @endforeach
    </section>
</x-layout.app>
