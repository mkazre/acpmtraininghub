@props(['noReply' => true])
<x-mail::layout>
<x-slot:header>
<x-mail::header :url="config('app.url')">
{{ setting('site_name', 'ACPM Training Hub') }}
</x-mail::header>
</x-slot:header>

{{ $slot }}

@isset($subcopy)
<x-slot:subcopy>
<x-mail::subcopy>
{{ $subcopy }}
</x-mail::subcopy>
</x-slot:subcopy>
@endisset

<x-slot:footer>
<x-mail::footer>
{{ setting('site_name', 'ACPM Training Hub') }}
Association of Construction Project Managers
{{ setting('contact_address', 'Spaces Office, Pegasus Building 1, 210 Amarand Avenue, Menlyn Maine Precinct, Waterkloof Glen Ext 2, Pretoria, 0181') }}
{{ setting('contact_phone', '+27 12 003 2892') }} | {{ setting('contact_email', 'admin@acpm.co.za') }}

@if($noReply)
This is an automated message, please don't reply to it.
@endif
</x-mail::footer>
</x-slot:footer>
</x-mail::layout>
