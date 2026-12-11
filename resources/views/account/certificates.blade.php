<x-layout.account title="My certificates">
    <x-slot:actions><a href="{{ route('my-learning.cpd-pdf') }}" class="btn btn-outline btn-md">Download CPD record (PDF)</a></x-slot:actions>
    <div class="grid gap-5" style="grid-template-columns: repeat(auto-fill, minmax(320px, 1fr))">
        @forelse($certificates as $c)
            <div class="card flex flex-col">
                <div class="p-6 flex flex-col gap-4 border-b border-acpm-line relative overflow-hidden">
                    <div class="absolute -right-10 -top-10 w-32 h-32 rounded-full bg-acpm-gold/15"></div>
                    <div class="flex justify-between items-center gap-3 relative">
                        <span class="text-[12px] font-semibold tracking-[1px] text-acpm-muted">CERTIFICATE OF COMPLETION</span>
                        @if($c->isValid())<span class="chip chip-success">✓ Verified</span>@else<span class="chip chip-danger">Revoked</span>@endif
                    </div>
                    <p class="m-0 font-heading text-[22px] font-semibold leading-[1.25] relative">{{ $c->course_title }}</p>
                    <div class="grid grid-cols-2 gap-3 text-[14px] relative">
                        <div><span class="block text-acpm-muted">Completed</span><strong>{{ $c->issued_at->format('j M Y') }}</strong></div>
                        <div><span class="block text-acpm-muted">CPD credits</span><strong>{{ rtrim(rtrim(number_format($c->cpd_credits, 2), '0'), '.') }}</strong></div>
                        <div class="col-span-2"><span class="block text-acpm-muted">Certificate no.</span><strong class="font-mono text-[13px]">{{ $c->number }}</strong></div>
                    </div>
                </div>
                <div class="p-4 flex flex-wrap gap-2 mt-auto">
                    @if($c->isValid())
                        <a href="{{ route('certificates.download', $c) }}" class="btn btn-primary btn-sm flex-1">Download PDF</a>
                        <a href="{{ route('certificates.verify', $c->number) }}" target="_blank" class="btn btn-outline btn-sm">Verify</a>
                        <a href="https://www.linkedin.com/profile/add?{{ http_build_query(['startTask' => 'CERTIFICATION_NAME', 'name' => $c->course_title, 'organizationName' => 'ACPM Training Hub', 'issueYear' => $c->issued_at->year, 'issueMonth' => $c->issued_at->month, 'certUrl' => route('certificates.verify', $c->number), 'certId' => $c->number]) }}" target="_blank" rel="noopener" class="btn btn-outline btn-sm" title="Add to LinkedIn profile"><x-social-icon network="linkedin" /><span class="sr-only">Add to LinkedIn</span></a>
                    @endif
                </div>
            </div>
        @empty
            <div class="card p-10 col-span-full text-center">
                <p class="m-0 font-heading text-[22px] font-semibold">No certificates yet</p>
                <p class="text-acpm-muted mt-2 mb-5">Complete a programme to earn a verifiable PrivySeal certificate.</p>
                <a href="{{ route('catalogue') }}" class="btn btn-primary btn-md">Browse programmes</a>
            </div>
        @endforelse
    </div>
    {{ $certificates->links('components.pagination') }}
</x-layout.account>
