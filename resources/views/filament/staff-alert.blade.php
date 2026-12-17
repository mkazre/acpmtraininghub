<div style="display:flex;flex-direction:column;gap:12px">
    @foreach($alert->lines ?? [] as $line)
        <p style="white-space:pre-line;overflow-wrap:anywhere">{{ $line }}</p>
    @endforeach
    <p style="color:#4A5A6E">To: {{ implode(', ', $alert->recipients ?? []) }}</p>
    @if($alert->error)<p style="color:#B91C1C">Last problem: {{ $alert->error }}</p>@endif
    @if($alert->url)<p><a href="{{ $alert->url }}" style="color:#012D6B;font-weight:600;text-decoration:underline">Open</a></p>@endif
</div>
