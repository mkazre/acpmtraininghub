{{--
    A form's answers laid out like the form: steps as sections, repeating groups as tables, files as links.
    Plain tables with their own styles, so the same view works on the website, in the admin panel and in PDFs.
    $form, $data, $files (by id), $submission (for file links, optional), $audience ('public' or 'staff'), $pdf
--}}
@php
    $audience ??= 'public';
    $files ??= [];
    $pdf ??= false;
    $submission ??= null;
    $fileLink = fn ($id) => $submission && ! $pdf && isset($files[$id]) ? route('form-files.show', [$submission, $id]) : null;
    $steps = \App\Support\FormEngine::steps($form, $audience);
    $shown = fn ($item) => ! empty($item['name']) && array_key_exists($item['name'], (array) $data);
    $fileList = function ($ids) use ($files, $fileLink) {
        $out = [];
        foreach ((array) $ids as $fid) {
            $name = e($files[$fid]['name'] ?? 'File');
            $out[] = ($url = $fileLink($fid)) ? '<a href="'.e($url).'" target="_blank" rel="noopener">'.$name.'</a>' : $name;
        }

        return $out ? implode('<br>', $out) : '<span class="fa-muted">No file</span>';
    };
@endphp
@once
<style>
    .form-answers { font-size: 14px; line-height: 1.5; color: #1A2433; }
    .form-answers h3 { margin: 18px 0 6px; font-size: 16px; font-weight: 600; border-bottom: 1px solid #DDE3EA; padding-bottom: 4px; }
    .form-answers table { width: 100%; border-collapse: collapse; margin: 0 0 6px; }
    .form-answers td, .form-answers th { padding: 6px 8px; vertical-align: top; text-align: left; border-bottom: 1px solid #EEF1F5; }
    .form-answers .fa-q { width: 36%; color: #4A5A6E; }
    .form-answers .fa-grid th { background: #F4F6F9; font-weight: 600; font-size: 13px; }
    .form-answers .fa-grid td, .form-answers .fa-grid th { border: 1px solid #DDE3EA; }
    .form-answers .fa-group { font-weight: 600; padding-top: 10px; }
    .form-answers .fa-muted { color: #8792A2; }
    .form-answers a { color: #012D6B; text-decoration: underline; }
</style>
@endonce
<div class="form-answers">
    @foreach($steps as $s)
        @php $items = collect($s['items'])->filter($shown); @endphp
        @continue($items->isEmpty())
        @if($s['title'])<h3>{{ $s['title'] }}</h3>@endif
        <table>
            @foreach($items as $item)
                @php $type = $item['type'] ?? 'text'; $value = $data[$item['name']] ?? null; @endphp
                @if($type === 'group')
                    @php $subs = collect((array) ($item['fields'] ?? []))->filter(fn ($f) => ! empty($f['name']) && ! in_array($f['type'] ?? '', ['heading', 'paragraph'])); @endphp
                    <tr><td colspan="2" class="fa-group">{{ $item['label'] ?? $item['name'] }}</td></tr>
                    <tr><td colspan="2">
                        @if(empty($value))
                            <span class="fa-muted">None entered</span>
                        @else
                            <table class="fa-grid">
                                <thead><tr>@foreach($subs as $f)<th>{{ $f['label'] ?? $f['name'] }}</th>@endforeach</tr></thead>
                                <tbody>
                                    @foreach((array) $value as $groupRow)
                                        <tr>@foreach($subs as $f)
                                            <td>@if(($f['type'] ?? '') === 'file'){!! $fileList($groupRow[$f['name']] ?? []) !!}@else{!! nl2br(e(\App\Support\FormEngine::text($f, $groupRow[$f['name']] ?? null, $files, (array) $groupRow))) !!}@endif</td>
                                        @endforeach</tr>
                                    @endforeach
                                </tbody>
                            </table>
                        @endif
                    </td></tr>
                @else
                    @php $text = $type === 'file' ? null : \App\Support\FormEngine::text($item, $value, $files, (array) $data); @endphp
                    <tr>
                        <td class="fa-q">{{ $item['label'] ?? $item['name'] }}</td>
                        <td>@if($type === 'file'){!! $fileList($value) !!}@elseif($text === '')<span class="fa-muted">Not answered</span>@else{!! nl2br(e($text)) !!}@endif</td>
                    </tr>
                @endif
            @endforeach
        </table>
    @endforeach
</div>
