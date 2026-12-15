@props(['url'])
@php
    // Mail apps cannot show SVG logos, so those fall back to the standard one
    $custom = setting('logo');
    $logo = $custom && ! str_ends_with(strtolower($custom), '.svg') ? url(media_url($custom)) : asset('images/email-logo.png');
@endphp
<tr>
<td align="center">
<table class="header" align="center" width="600" cellpadding="0" cellspacing="0" role="presentation">
<tr>
<td class="header-cell" align="left">
<a href="{{ $url }}"><img src="{{ $logo }}" class="logo" width="200" alt="{{ trim(strip_tags($slot)) }}"></a>
</td>
</tr>
</table>
</td>
</tr>
