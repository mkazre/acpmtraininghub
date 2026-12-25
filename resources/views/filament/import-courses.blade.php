@php $fetches = $this->videoFetches(); @endphp
<div style="display:flex;flex-direction:column;gap:24px;color:#12263F">
    @if($this->result)
        <div style="border:1px solid #DDE3EA;border-left:4px solid {{ $this->checked ? '#A29061' : '#17663A' }};background:#fff;padding:20px 24px">
            <p style="margin:0 0 12px;font-weight:700;font-size:18px">{{ $this->checked ? 'This is what will happen. Nothing has been saved yet.' : 'Done.' }}</p>
            <table style="width:100%;border-collapse:collapse;font-size:14px">
                <tr style="text-align:left;color:#4A5A6E"><th style="padding:6px 8px 6px 0">Course</th><th style="padding:6px 8px">Questions</th><th style="padding:6px 8px">Video</th><th style="padding:6px 0 6px 8px">What happens</th></tr>
                @foreach($this->result as $row)
                    <tr style="border-top:1px solid #EEF1F5">
                        <td style="padding:6px 8px 6px 0;font-weight:600">{{ $row['title'] }}</td>
                        <td style="padding:6px 8px">{{ ! empty($row['bundle']) ? 'Bundle of '.$row['bundle'] : ($row['questions'] ?: 'No quiz') }}</td>
                        <td style="padding:6px 8px">{{ $row['video'] ? 'Fetched by Bunny' : 'None' }}</td>
                        <td style="padding:6px 0 6px 8px">{{ $row['outcome'] }}</td>
                    </tr>
                @endforeach
            </table>
        </div>
    @endif

    @if($fetches->isNotEmpty())
        <div style="border:1px solid #DDE3EA;background:#fff;padding:20px 24px">
            <div style="display:flex;justify-content:space-between;align-items:center;gap:12px;flex-wrap:wrap;margin-bottom:12px">
                <div>
                    <p style="margin:0;font-weight:700;font-size:18px">Videos Bunny is fetching</p>
                    <p style="margin:4px 0 0;font-size:14px;color:#4A5A6E">The cron job checks every 5 minutes. A long video can take an hour or more.</p>
                </div>
                <x-filament::button wire:click="checkVideos" wire:loading.attr="disabled" color="gray" icon="heroicon-o-arrow-path">Check now</x-filament::button>
            </div>
            <table style="width:100%;border-collapse:collapse;font-size:14px">
                <tr style="text-align:left;color:#4A5A6E"><th style="padding:6px 8px 6px 0">Course</th><th style="padding:6px 8px">Status</th><th style="padding:6px 0 6px 8px"></th></tr>
                @foreach($fetches as $f)
                    <tr style="border-top:1px solid #EEF1F5">
                        <td style="padding:6px 8px 6px 0;font-weight:600">
                            @if($course = $f->lesson?->course)<a href="{{ url('/admin/courses/'.$course->id.'/edit') }}" style="color:#0B4DA2">{{ $course->title }}</a> <span style="font-weight:400;color:#4A5A6E">({{ $course->status === 'published' ? 'published' : 'draft' }})</span>@else{{ $f->title }}@endif
                        </td>
                        <td style="padding:6px 8px;color:{{ ['done' => '#17663A', 'failed' => '#B42318'][$f->status] ?? '#8A6D1F' }}">
                            {{ \App\Models\VideoFetch::STATUS[$f->status] ?? $f->status }}@if($f->message && $f->status !== 'done')<span style="color:#4A5A6E">: {{ $f->message }}</span>@endif
                        </td>
                        <td style="padding:6px 0 6px 8px;text-align:right">
                            @if($f->status === 'failed')<x-filament::link tag="button" wire:click="retry({{ $f->id }})">Send again</x-filament::link>@endif
                        </td>
                    </tr>
                @endforeach
            </table>
        </div>
    @endif
</div>
