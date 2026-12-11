@if($text = setting('announcement_text'))
    <div class="alert alert-info flex flex-wrap items-center justify-between gap-3">
        <span>{{ $text }}</span>
        @if($url = setting('announcement_url'))<a href="{{ $url }}" class="btn btn-primary btn-sm">{{ setting('announcement_link_label', 'Renew now') }}</a>@endif
    </div>
@endif
