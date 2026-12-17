@php
    // The field this fills sits next to it, in the same form or repeater row
    $path = isset($target) && isset($field) ? preg_replace('/_upload$/', '', $field->getStatePath()) : null;
    $quality = \App\Services\Bunny\VideoLibrary::quality();
@endphp
<div x-data="acpmVideoUpload(@js($path))" wire:ignore style="border:1px solid #DDE3EA;background:#F7F9FC;color:#12263F;padding:14px 16px;font-size:14px">
    <input type="file" accept="video/*,.mkv" x-ref="file" style="display:none" @change="pick($event.target.files[0]); $event.target.value = ''">
    <div style="display:flex;flex-wrap:wrap;align-items:center;gap:10px 16px">
        <button type="button" x-show="state !== 'uploading'" @click="$refs.file.click()" style="background:#012D6B;color:#fff;font-weight:600;padding:8px 14px;border:0;cursor:pointer" x-text="state === 'done' ? 'Upload another video' : 'Upload a video'">Upload a video</button>
        <button type="button" x-show="state === 'uploading'" x-cloak @click="stop()" style="background:#fff;color:#12263F;font-weight:600;padding:7px 14px;border:1px solid #B9C4D2;cursor:pointer">Stop</button>
        <span style="color:#4A5A6E">
            <span x-show="state === 'idle'">Goes straight to Bunny, at most {{ $quality }}p. Any size.</span>
            <span x-show="state === 'uploading'" x-cloak><strong x-text="percent + '%'"></strong> of <span x-text="name"></span>. Keep this page open.</span>
            <span x-show="state === 'done'" x-cloak><strong style="color:#17663A">Uploaded.</strong> {{ $path ? 'The link is filled in: save the page.' : '' }} Bunny now prepares the video, which can take a few minutes.</span>
            <span x-show="state === 'failed'" x-cloak role="alert" style="color:#A32020" x-text="error"></span>
        </span>
    </div>
    <div x-show="state === 'uploading'" x-cloak role="progressbar" aria-label="Upload" aria-valuemin="0" aria-valuemax="100" :aria-valuenow="percent" style="height:6px;background:#DDE3EA;margin-top:12px"><div style="height:6px;background:#012D6B" :style="'width:' + percent + '%'"></div></div>
</div>
