@php($on = \App\Services\Bunny\Bunny::on())
<div wire:ignore x-data="{
        s: @js($this->overview()), running: null, start: 0, error: '', note: '',
        size(b) { return b >= 1073741824 ? (b / 1073741824).toFixed(1) + ' GB' : b >= 1048576 ? (b / 1048576).toFixed(0) + ' MB' : Math.ceil(b / 1024) + ' KB' },
        n(x) { return Number(x).toLocaleString('en-ZA') },
        async run(what) {
            this.running = what; this.error = ''; this.note = ''; this.start = what === 'copy' ? this.s.waiting : this.s.copied;
            let stuck = 0;
            while (this.running) {
                let r;
                try { r = await this.$wire.step(what) } catch (e) { r = null }
                if (!r) { this.error = 'The connection was interrupted. Click again to continue.'; break }
                this.s = r.state;
                if (r.failed) { this.error = r.failed; break }
                if (r.left === 0) { this.note = what === 'copy' ? 'All files are copied to Bunny. Open a few materials and images to check, then free up the space.' : 'Done. The space on the hosting is free again.'; break }
                stuck = r.done ? 0 : stuck + 1;
                if (stuck > 2) { this.error = 'Some files could not be checked. Click Move existing files again.'; break }
            }
            this.running = null;
        },
        get percent() { const left = this.running === 'copy' ? this.s.waiting : this.s.copied; return this.start ? Math.round((1 - left / this.start) * 100) : 0 },
    }" style="border:1px solid #DDE3EA;background:#fff;color:#12263F;padding:20px 24px;font-size:14px">
    <p style="margin:0 0 12px;font-weight:700;font-size:18px">Your files</p>
    <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(200px,1fr));gap:16px">
        @foreach(['bunny' => 'At Bunny', 'waiting' => 'Only on the hosting', 'copied' => 'On both: can be freed up', 'old' => 'Old full website backups'] as $key => $label)
            <div style="border-top:3px solid #012D6B;background:#F7F9FC;padding:12px 14px"><p style="margin:0;color:#4A5A6E">{{ $label }}</p><p style="margin:4px 0 0;font-weight:700;font-size:18px"><span x-text="size(s.{{ $key }}_size)"></span></p><p style="margin:0;color:#4A5A6E"><span x-text="n(s.{{ $key }})"></span> files</p></div>
        @endforeach
    </div>
    @if(! $on)
        <p style="margin:16px 0 0;color:#4A5A6E">Switch on "Save new files at Bunny" and save, then refresh this page to move your files.</p>
    @else
        <div style="display:flex;flex-wrap:wrap;gap:10px;margin-top:18px" x-show="!running">
            <button type="button" x-show="s.waiting" @click="run('copy')" style="background:#012D6B;color:#fff;font-weight:600;padding:9px 16px;border:0;cursor:pointer">1. Move existing files</button>
            <button type="button" x-show="s.copied && !s.waiting" @click="if (confirm('Delete the copies on the hosting? Each file is first compared with the one at Bunny.')) run('free')" style="background:#012D6B;color:#fff;font-weight:600;padding:9px 16px;border:0;cursor:pointer">2. Free up space on the hosting</button>
            <button type="button" x-show="s.old" @click="if (confirm('Delete all old full website backups? Download a full backup in cPanel first. New backups hold the database and go to Bunny.')) $wire.deleteOldBackups().then(r => s = r)" style="background:#fff;color:#A32020;font-weight:600;padding:8px 16px;border:1px solid #A32020;cursor:pointer">Delete old full backups</button>
        </div>
        <div x-show="running" x-cloak style="margin-top:18px">
            <p style="margin:0 0 8px" aria-live="polite"><strong x-text="percent + '%'"></strong> <span x-text="running === 'copy' ? 'copied. Keep this page open; you can stop and continue at any time.' : 'checked and removed from the hosting.'"></span></p>
            <div style="height:8px;background:#DDE3EA"><div style="height:8px;background:#012D6B" :style="'width:' + percent + '%'"></div></div>
            <button type="button" @click="running = null" style="margin-top:12px;background:#fff;font-weight:600;padding:7px 14px;border:1px solid #B9C4D2;cursor:pointer">Stop</button>
        </div>
        <p x-show="!s.waiting && !s.copied && !running && !note" style="margin:16px 0 0;color:#17663A;font-weight:600">Everything is at Bunny.</p>
    @endif
    <p x-show="note" x-cloak x-text="note" style="margin:14px 0 0;color:#17663A;font-weight:600"></p>
    <p x-show="error" x-cloak x-text="error" role="alert" style="margin:14px 0 0;color:#A32020;font-weight:600"></p>
</div>
