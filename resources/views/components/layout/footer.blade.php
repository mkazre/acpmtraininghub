@php
    $programmes = \App\Models\Menu::tree('footer_programmes');
    $hub = \App\Models\Menu::tree('footer_hub')->filter->visibleTo();
    $phone = setting('contact_phone', '+27 12 003 2892');
    $emails = array_filter([setting('contact_email', 'admin@acpm.co.za'), setting('events_email', 'events@acpm.co.za')]);
    $address = setting('contact_address', 'Spaces Office, Pegasus Building 1, 210 Amarand Avenue, Menlyn Maine Precinct, Waterkloof Glen Ext 2, Pretoria, 0181');
    $socials = array_filter((array) setting('socials', []));
@endphp
<footer class="acpm-foot w-full bg-acpm-navy text-acpm-on-navy text-[15px] leading-[1.6]">
    <div class="max-w-[1240px] mx-auto px-5 sm:px-10 pt-[72px] pb-8 flex flex-col gap-12">
        <div class="flex flex-wrap gap-x-14 gap-y-10">
            <div class="flex-[2_1_300px] flex flex-col gap-4">
                <a href="{{ url('/') }}" class="self-start block"><img src="{{ asset('images/acpm-training-hub-logo-white.png') }}" alt="{{ setting('site_name', 'ACPM Training Hub') }} – Association of Construction Project Managers" width="640" height="223" loading="lazy" class="block w-[230px] h-auto"></a>
                <p class="m-0 max-w-[360px]">{{ setting('footer_tagline', 'CPD should build your career, not merely fill your compliance record.') }}</p>
                @if($socials)
                    <div class="flex gap-2 pt-2">
                        @foreach($socials as $network => $url)
                            <a href="{{ $url }}" target="_blank" rel="noopener" aria-label="{{ ucfirst($network) }}" class="w-10 h-10 border border-white/25 flex items-center justify-center hover:border-white">
                                <x-social-icon :network="$network" />
                            </a>
                        @endforeach
                    </div>
                @endif
            </div>
            <div class="flex-[1_1_180px] flex flex-col gap-2.5">
                <p class="m-0 mb-1 text-[13px] font-semibold tracking-[.8px] text-acpm-gold-light">PROGRAMMES</p>
                @foreach($programmes as $item)
                    <a href="{{ $item->href }}">{{ $item->label }}</a>
                @endforeach
            </div>
            <div class="flex-[1_1_140px] flex flex-col gap-2.5">
                <p class="m-0 mb-1 text-[13px] font-semibold tracking-[.8px] text-acpm-gold-light">THE HUB</p>
                @foreach($hub as $item)
                    <a href="{{ $item->href }}">{{ $item->label }}</a>
                @endforeach
            </div>
            <div class="flex-[1.4_1_240px] flex flex-col gap-2.5">
                <p class="m-0 mb-1 text-[13px] font-semibold tracking-[.8px] text-acpm-gold-light">CONTACT</p>
                <a href="tel:{{ preg_replace('/[^\d+]/', '', $phone) }}">{{ $phone }}</a>
                @foreach($emails as $email)
                    <a href="mailto:{{ $email }}">{{ $email }}</a>
                @endforeach
                <p class="m-0">{{ $address }}</p>
            </div>
        </div>
        <div class="border-t border-white/15 pt-6 flex flex-wrap justify-between gap-3 text-[14px] text-[#AEBBCC]">
            <p class="m-0">© {{ now()->year }} {{ setting('site_name', 'ACPM Training Hub') }}. All rights reserved.</p>
            <p class="m-0 flex flex-wrap gap-x-5 gap-y-1">
                @if($privacy = \App\Models\Page::where('slug', 'privacy-policy')->published()->first())<a href="{{ $privacy->url }}" class="!text-[#AEBBCC] hover:!text-white">Privacy &amp; POPIA</a>@endif
                @if($terms = \App\Models\Page::where('slug', 'terms-and-conditions')->published()->first())<a href="{{ $terms->url }}" class="!text-[#AEBBCC] hover:!text-white">Terms</a>@endif
                @if($refunds = \App\Models\Page::where('slug', 'refund-policy')->published()->first())<a href="{{ $refunds->url }}" class="!text-[#AEBBCC] hover:!text-white">Refunds</a>@endif
                <a href="{{ route('certificates.lookup') }}" class="!text-[#AEBBCC] hover:!text-white">Verify a certificate</a>
                <span>Certificates verified with PrivySeal</span>
            </p>
        </div>
    </div>
</footer>
