@props([
    'url',
    'color' => 'primary',
    'align' => 'left',
])
@php $fill = ['success' => '#17663A', 'green' => '#17663A', 'error' => '#A4262C', 'red' => '#A4262C'][$color] ?? '#012D6B'; @endphp
<table class="action" align="{{ $align }}" width="100%" cellpadding="0" cellspacing="0" role="presentation">
<tr>
<td align="{{ $align }}">
<table class="button-table" border="0" cellpadding="0" cellspacing="0" role="presentation">
<tr>
<td align="center" bgcolor="{{ $fill }}" style="background-color: {{ $fill }}; border: 0; border-radius: 0; mso-padding-alt: 14px 30px;">
<a href="{{ $url }}" class="button" style="background-color: {{ $fill }};" target="_blank" rel="noopener">{!! $slot !!}</a>
</td>
</tr>
</table>
</td>
</tr>
</table>
