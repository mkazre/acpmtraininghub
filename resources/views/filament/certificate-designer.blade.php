@php
    $record = $getRecord();
    $bg = $record?->background ? \Illuminate\Support\Facades\Storage::disk('public')->url($record->background) : null;
    $keys = \App\Models\CertificateTemplate::FIELD_KEYS;
    $samples = [
        'recipient_name' => '[Learner name]', 'course_title' => '[Programme title]', 'issued_date' => 'Completed '.now()->format('j F Y'), 'completed_date' => now()->format('j F Y'),
        'cpd_credits' => '3 CPD credits', 'number' => 'Certificate no. ACPM-'.now()->year.'-000123', 'verify_url' => 'Verify at '.url('/certificates/verify/…'),
        'facilitator' => '[Facilitator name]', 'member_no' => 'Member no. [0000]', 'id_number' => 'ID no. [0000000000000]', 'id_number_masked' => 'ID no. *********[0000]',
        'council' => '[Professional council]', 'council_reg_no' => 'Registration no. [0000]', 'topics' => '1. [Topic one] · [code] · 0.5 CPD credits', 'cpd_details' => 'Initial Validation Number: [number]',
    ];
@endphp
<div
    x-data="{
        state: $wire.$entangle(@js($getStatePath())),
        sel: null,
        drag: null,
        landscape: true,
        keys: @js($keys),
        samples: @js($samples),
        init() {
            if (! Array.isArray(this.state)) this.state = [];
            this.$watch('$wire.data.orientation', v => this.landscape = v !== 'portrait');
            this.landscape = ($wire.data?.orientation ?? 'landscape') !== 'portrait';
        },
        label(f) { return f.key === 'static_text' ? (f.text || 'Text') : (f.key === 'qr' ? '' : (this.samples[f.key] ?? f.key)); },
        start(e, i) {
            this.sel = i;
            const r = this.$refs.canvas.getBoundingClientRect();
            this.drag = { i, r };
            e.preventDefault();
        },
        move(e) {
            if (! this.drag) return;
            const { i, r } = this.drag;
            const x = Math.min(100, Math.max(0, (e.clientX - r.left) / r.width * 100));
            const y = Math.min(100, Math.max(0, (e.clientY - r.top) / r.height * 100));
            this.state[i].x = Math.round(x * 2) / 2;
            this.state[i].y = Math.round(y * 2) / 2;
        },
        end() { this.drag = null; },
        add(key) {
            this.state.push({ key, text: key === 'static_text' ? 'New text' : null, x: 50, y: 50, font_size: 14, font_weight: '400', color: '#12263F', align: 'center', width: 60, size: 20 });
            this.sel = this.state.length - 1;
        },
        remove() { if (this.sel === null) return; this.state.splice(this.sel, 1); this.sel = null; },
        reset() { if (confirm('Reset to the ACPM default layout?')) { this.state = @js(\App\Models\CertificateTemplate::defaultFields()); this.sel = null; } },
        box(f) {
            const align = f.align ?? 'center';
            const tx = align === 'left' ? '0' : (align === 'right' ? '-100%' : '-50%');
            if (f.key === 'qr') return `left:${f.x}%;top:${f.y}%;transform:translate(-50%,-50%);width:${(f.size ?? 20) * 0.5 * (this.landscape ? 0.707 : 1)}%;aspect-ratio:1`;
            return `left:${f.x}%;top:${f.y}%;width:${f.width ?? 60}%;transform:translateX(${tx});text-align:${align};font-size:${(f.font_size ?? 14) * 0.13}cqw;font-weight:${f.font_weight ?? 400};color:${f.color ?? '#12263F'}`;
        },
    }"
    x-on:pointermove.window="move($event)" x-on:pointerup.window="end()"
    class="cd"
>
    <style>
        .cd { display: grid; grid-template-columns: minmax(0, 1fr) 260px; gap: 18px; }
        @media (max-width: 1200px) { .cd { grid-template-columns: 1fr; } }
        .cd-canvas { position: relative; background: #fff; border: 1px solid #CBD5E1; container-type: inline-size; overflow: hidden; user-select: none; box-shadow: 0 12px 30px -12px rgba(1,45,107,.25); }
        .cd-canvas .bgimg { position: absolute; inset: 0; width: 100%; height: 100%; object-fit: cover; }
        .cd-frame { position: absolute; inset: 3.6%; border: 2px solid #012D6B; } .cd-frame2 { position: absolute; inset: 4.9%; border: 1px solid #A29061; }
        .cd-band { position: absolute; left: 0; top: 0; bottom: 0; width: 1.7%; background: #012D6B; border-right: .6cqw solid #A29061; }
        .cd-f { position: absolute; cursor: move; padding: 1px 2px; line-height: 1.2; font-family: 'Source Sans 3', 'Open Sans', sans-serif; outline: 1px dashed transparent; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
        .cd-f:hover { outline-color: #94A3B8; }
        .cd-f.on { outline: 2px solid #A29061; background: rgba(226,214,180,.18); }
        .cd-qr { background: repeating-conic-gradient(#12263F 0 25%, #fff 0 50%) 0 0 / 20% 20%; border: 3px solid #12263F; }
        .cd-panel { border: 1px solid #E3E7ED; padding: 14px; display: flex; flex-direction: column; gap: 10px; font-size: 13px; }
        .dark .cd-panel { border-color: rgba(255,255,255,.1); }
        .cd-panel label { display: flex; flex-direction: column; gap: 3px; font-weight: 600; font-size: 12px; color: #64748B; }
        .cd-panel input, .cd-panel select { border: 1px solid #CBD5E1; padding: 6px 8px; font-size: 13px; background: transparent; color: inherit; width: 100%; }
        .cd-row { display: grid; grid-template-columns: 1fr 1fr; gap: 8px; }
        .cd-btn { border: 1px solid #CBD5E1; background: transparent; padding: 6px 10px; font-size: 12.5px; font-weight: 600; cursor: pointer; color: inherit; }
        .cd-btn:hover { border-color: #012D6B; }
        .cd-btn.danger { color: #BE123C; border-color: #FECDD3; }
        .cd-logo { position: absolute; left: 50%; top: 7.4%; height: 9.7%; transform: translateX(-50%); }
    </style>

    <div>
        <div x-ref="canvas" class="cd-canvas" :style="landscape ? 'aspect-ratio: 842/595' : 'aspect-ratio: 595/842; max-width: 520px; margin: 0 auto'" x-on:pointerdown.self="sel = null">
            @if($bg)
                <img src="{{ $bg }}" class="bgimg" alt="">
            @else
                <div class="cd-band"></div><div class="cd-frame"></div><div class="cd-frame2"></div>
                <img src="{{ asset('images/acpm-training-hub-logo.png') }}" class="cd-logo" alt="">
            @endif
            <template x-for="(f, i) in state" :key="i">
                <div class="cd-f" :class="{ on: sel === i, 'cd-qr': f.key === 'qr' }" :style="box(f)" x-on:pointerdown="start($event, i)" x-text="label(f)"></div>
            </template>
        </div>
        <p style="font-size:12px;color:#64748B;margin-top:8px">Sample values are shown; real certificates use the learner’s details. Positions are saved as percentages so they scale exactly onto the A4 PDF.</p>
    </div>

    <div class="cd-panel">
        <label>Add field
            <select x-on:change="add($event.target.value); $event.target.value = ''">
                <option value="">Choose…</option>
                @foreach($keys as $k => $l)<option value="{{ $k }}">{{ $l }}</option>@endforeach
            </select>
        </label>
        <template x-if="sel !== null && state[sel]">
            <div style="display:flex;flex-direction:column;gap:10px">
                <strong x-text="keys[state[sel].key] ?? state[sel].key" style="font-size:14px"></strong>
                <template x-if="state[sel].key === 'static_text'"><label>Text<input x-model="state[sel].text"></label></template>
                <div class="cd-row">
                    <label>X %<input type="number" step="0.5" x-model.number="state[sel].x"></label>
                    <label>Y %<input type="number" step="0.5" x-model.number="state[sel].y"></label>
                </div>
                <template x-if="state[sel].key === 'qr'"><label>Size<input type="range" min="8" max="40" x-model.number="state[sel].size"></label></template>
                <template x-if="state[sel].key !== 'qr'">
                    <div style="display:flex;flex-direction:column;gap:10px">
                        <div class="cd-row">
                            <label>Font size (pt)<input type="number" min="6" max="72" x-model.number="state[sel].font_size"></label>
                            <label>Width %<input type="number" min="5" max="100" x-model.number="state[sel].width"></label>
                        </div>
                        <div class="cd-row">
                            <label>Weight<select x-model="state[sel].font_weight"><option value="400">Regular</option><option value="600">Semibold</option><option value="700">Bold</option></select></label>
                            <label>Align<select x-model="state[sel].align"><option value="left">Left</option><option value="center">Centre</option><option value="right">Right</option></select></label>
                        </div>
                        <label>Colour
                            <div style="display:flex;gap:6px;align-items:center">
                                <input type="color" x-model="state[sel].color" style="width:42px;height:30px;padding:0">
                                <template x-for="c in ['#012D6B','#A29061','#12263F','#4A5A6E','#FFFFFF']"><button type="button" x-on:click="state[sel].color = c" :style="`width:22px;height:22px;border:1px solid #CBD5E1;background:${c}`"></button></template>
                            </div>
                        </label>
                    </div>
                </template>
                <button type="button" class="cd-btn danger" x-on:click="remove()">Remove field</button>
            </div>
        </template>
        <p x-show="sel === null" style="color:#64748B;margin:0">Click a field on the canvas to edit it, or drag to move.</p>
        <button type="button" class="cd-btn" x-on:click="reset()" style="margin-top:auto">Reset to default layout</button>
    </div>
</div>
