@props(['noReply' => true])
@php
    $site = setting('site_name', 'ACPM Training Hub');
    $phone = setting('contact_phone', '+27 12 003 2892');
    $email = setting('contact_email', 'admin@acpm.co.za');
    $address = setting('contact_address', 'Spaces Office, Pegasus Building 1, 210 Amarand Avenue, Menlyn Maine Precinct, Waterkloof Glen Ext 2, Pretoria, 0181');
    $socials = array_filter((array) setting('socials', []));
    $privacy = \App\Models\Page::where('slug', 'privacy-policy')->published()->first();
@endphp
<x-mail::layout>
<x-slot:header>
<x-mail::header :url="config('app.url')">
{{ $site }}
</x-mail::header>
</x-slot:header>

{!! $slot !!}

@isset($subcopy)
<x-slot:subcopy>
<x-mail::subcopy>
{!! $subcopy !!}
</x-mail::subcopy>
</x-slot:subcopy>
@endisset

<x-slot:footer>
<x-mail::footer>
<p class="footer-name">{{ $site }}</p>
<p class="footer-org">ASSOCIATION OF CONSTRUCTION PROJECT MANAGERS</p>
<p>{{ $address }}</p>
<p><a href="tel:{{ preg_replace('/[^\d+]/', '', $phone) }}">{{ $phone }}</a> &nbsp;|&nbsp; <a href="mailto:{{ $email }}">{{ $email }}</a></p>
@if($socials)
<p>@foreach($socials as $network => $link)<a href="{{ $link }}">{{ ['linkedin' => 'LinkedIn', 'youtube' => 'YouTube', 'x' => 'X'][$network] ?? ucfirst($network) }}</a>@if(! $loop->last) &nbsp;|&nbsp; @endif @endforeach</p>
@endif
<p><a href="{{ url('/') }}">Visit the website</a> &nbsp;|&nbsp; <a href="{{ route('my-learning') }}">My learning</a> &nbsp;|&nbsp; <a href="{{ route('certificates.lookup') }}">Verify a certificate</a>@if($privacy) &nbsp;|&nbsp; <a href="{{ url($privacy->url) }}">Privacy &amp; POPIA</a>@endif</p>
<p class="footer-legal">@if($noReply)This is an automated message, please don't reply to it. For help, email <a href="mailto:{{ $email }}">{{ $email }}</a>.<br>@endif© {{ date('Y') }} {{ $site }}. All rights reserved.</p>
</x-mail::footer>
</x-slot:footer>
</x-mail::layout>
