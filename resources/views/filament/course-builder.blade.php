<x-filament-panels::page>
<style>
    .cb { display: grid; grid-template-columns: minmax(0, 1fr) 300px; gap: 24px; align-items: start; }
    @media (max-width: 1100px) { .cb { grid-template-columns: 1fr; } }
    .cb-sec { background: #fff; border: 1px solid #E3E7ED; margin-bottom: 16px; }
    .dark .cb-sec { background: rgb(24 24 27); border-color: rgba(255,255,255,.1); }
    .cb-sec-head { display: flex; align-items: center; gap: 10px; padding: 14px 16px; background: #012D6B; color: #fff; }
    .cb-sec-head input { background: transparent; border: 0; color: #fff; font-weight: 600; font-size: 16px; flex: 1; padding: 4px 6px; outline: none; font-family: 'Source Sans 3', sans-serif; }
    .cb-sec-head input:focus { background: rgba(255,255,255,.12); }
    .cb-sec.loose .cb-sec-head { background: #4A5A6E; }
    .cb-sec.final .cb-sec-head { background: #A29061; color: #12263F; }
    .cb-list { min-height: 46px; padding: 8px; display: flex; flex-direction: column; gap: 6px; }
    .cb-item { border: 1px solid #E3E7ED; background: #F8FAFC; }
    .dark .cb-item { background: rgb(39 39 42); border-color: rgba(255,255,255,.08); }
    .cb-row { display: flex; align-items: center; gap: 8px; padding: 8px 10px; }
    .cb-row input.cb-title { flex: 1; border: 0; background: transparent; font-weight: 600; font-size: 14.5px; padding: 4px 6px; outline: none; color: inherit; min-width: 0; }
    .cb-row input.cb-title:focus { background: #fff; box-shadow: inset 0 0 0 1px #012D6B; }
    .dark .cb-row input.cb-title:focus { background: #000; }
    .cb-handle { cursor: grab; color: #94A3B8; display: flex; }
    .cb-ico { width: 26px; height: 26px; display: flex; align-items: center; justify-content: center; background: #E8EEF7; color: #012D6B; flex-shrink: 0; }
    .cb-ico.quiz { background: #F4EFE2; color: #7a6a3e; }
    .cb-ico.topic { background: transparent; color: #94A3B8; }
    .cb-meta { font-size: 12px; color: #64748B; white-space: nowrap; display: flex; gap: 6px; align-items: center; }
    .cb-chip { font-size: 11px; font-weight: 700; padding: 2px 6px; background: #E3E7ED; color: #12263F; text-transform: uppercase; letter-spacing: .4px; }
    .cb-chip.gold { background: #E2D6B4; }
    .cb-btn { display: inline-flex; align-items: center; gap: 4px; font-size: 12.5px; font-weight: 600; padding: 5px 8px; color: #012D6B; background: transparent; border: 0; cursor: pointer; text-decoration: none; white-space: nowrap; }
    .dark .cb-btn { color: #C7D4EA; }
    .cb-btn:hover { background: #E8EEF7; }
    .dark .cb-btn:hover { background: rgba(255,255,255,.08); }
    .cb-btn.danger:hover { color: #BE123C; background: #FFE4E6; }
    .cb-sec-head .cb-btn { color: #fff; }
    .cb-sec.final .cb-sec-head .cb-btn { color: #12263F; }
    .cb-sec-head .cb-btn:hover { background: rgba(255,255,255,.15); }
    .cb-children { padding: 0 10px 8px 46px; display: flex; flex-direction: column; gap: 4px; }
    .cb-child { display: flex; align-items: center; gap: 8px; background: #fff; border: 1px dashed #E3E7ED; padding: 4px 8px; }
    .dark .cb-child { background: transparent; border-color: rgba(255,255,255,.1); }
    .cb-add { display: flex; gap: 6px; padding: 8px; border-top: 1px solid #E3E7ED; }
    .dark .cb-add { border-color: rgba(255,255,255,.08); }
    .cb-add input { flex: 1; border: 1px solid #E3E7ED; padding: 8px 10px; font-size: 14px; background: #fff; min-width: 0; color: inherit; }
    .dark .cb-add input { background: transparent; border-color: rgba(255,255,255,.12); }
    .cb-add input:focus { outline: 2px solid #012D6B; outline-offset: -1px; }
    .cb-add.small input { padding: 5px 8px; font-size: 13px; }
    .cb-side { position: sticky; top: 80px; display: flex; flex-direction: column; gap: 16px; }
    .cb-card { background: #fff; border: 1px solid #E3E7ED; padding: 18px; }
    .dark .cb-card { background: rgb(24 24 27); border-color: rgba(255,255,255,.1); }
    .cb-card h3 { margin: 0 0 10px; font-size: 15px; font-weight: 700; }
    .cb-stat { display: flex; justify-content: space-between; font-size: 14px; padding: 6px 0; border-bottom: 1px solid #F1F5F9; }
    .dark .cb-stat { border-color: rgba(255,255,255,.06); }
    .cb-empty { text-align: center; font-size: 13px; color: #94A3B8; padding: 10px; }
    .fi-sortable-ghost { opacity: .35; outline: 2px dashed #A29061; }
</style>

<div class="cb">
    <div>
        {{-- Sections (sortable) --}}
        <div x-sortable x-on:end.stop="$wire.reorderSections($event.target.sortable.toArray())" data-sortable-animation-duration="180">
            @foreach($sections as $sec)
                @php $s = $sec['model']; @endphp
                <div class="cb-sec" x-sortable-item="{{ $s->id }}" wire:key="sec-{{ $s->id }}">
                    <div class="cb-sec-head">
                        <span class="cb-handle" x-sortable-handle style="color:#E2D6B4"><x-filament::icon icon="heroicon-m-bars-3" class="h-5 w-5" /></span>
                        <input value="{{ $s->title }}" x-on:change="$wire.renameSection({{ $s->id }}, $event.target.value)" aria-label="Section title">
                        <span class="cb-meta" style="color:#D5DEEA">{{ $sec['lessons']->count() }} lessons</span>
                        <button type="button" class="cb-btn" wire:click="addQuiz('section', {{ $s->id }})"><x-filament::icon icon="heroicon-m-plus" class="h-4 w-4" /> Section quiz</button>
                        <button type="button" class="cb-btn danger" wire:click="deleteSection({{ $s->id }})" wire:confirm="Remove this section? Its lessons will be kept as unsectioned."><x-filament::icon icon="heroicon-m-trash" class="h-4 w-4" /></button>
                    </div>
                    @include('filament.partials.cb-lessons', ['lessons' => $sec['lessons'], 'key' => (string) $s->id])
                    @foreach($sec['quizzes'] as $q)
                        <div style="padding: 0 8px 8px">@include('filament.partials.cb-quiz', ['q' => $q])</div>
                    @endforeach
                </div>
            @endforeach
        </div>

        {{-- Unsectioned lessons --}}
        <div class="cb-sec loose">
            <div class="cb-sec-head"><x-filament::icon icon="heroicon-m-inbox-stack" class="h-5 w-5" /><span style="flex:1;font-weight:600">{{ $sections->isEmpty() ? 'Lessons' : 'Unsectioned lessons' }}</span><span class="cb-meta" style="color:#E3E7ED">Drag lessons between sections</span></div>
            @include('filament.partials.cb-lessons', ['lessons' => $loose, 'key' => 'none'])
        </div>

        {{-- Add section --}}
        <form wire:submit="addSection" class="cb-sec" style="border-style:dashed">
            <div class="cb-add" style="border:0">
                <input wire:model="newSection" placeholder="New section title, e.g. Module 1: Foundations">
                <x-filament::button type="submit" icon="heroicon-m-plus" color="gray">Add section</x-filament::button>
            </div>
        </form>

        {{-- Final quizzes --}}
        <div class="cb-sec final">
            <div class="cb-sec-head"><x-filament::icon icon="heroicon-m-trophy" class="h-5 w-5" /><span style="flex:1;font-weight:600">Final assessment</span>
                <button type="button" class="cb-btn" wire:click="addQuiz('final')"><x-filament::icon icon="heroicon-m-plus" class="h-4 w-4" /> Add final quiz</button></div>
            <div class="cb-list">
                @forelse($finalQuizzes as $q)
                    @include('filament.partials.cb-quiz', ['q' => $q])
                @empty
                    <p class="cb-empty">No final assessment. Learners complete the programme after the last lesson.</p>
                @endforelse
            </div>
        </div>
    </div>

    <aside class="cb-side">
        <div class="cb-card">
            <h3>At a glance</h3>
            <div class="cb-stat"><span>Sections</span><strong>{{ $sections->count() }}</strong></div>
            <div class="cb-stat"><span>Lessons</span><strong>{{ $sections->sum(fn ($s) => $s['lessons']->count()) + $loose->count() }}</strong></div>
            <div class="cb-stat"><span>Total steps</span><strong>{{ $stepCount }}</strong></div>
            <div class="cb-stat"><span>Progression</span><strong>{{ $record->linear_progression ? 'Linear' : 'Free-form' }}</strong></div>
            <div class="cb-stat" style="border:0"><span>CPD credits</span><strong>{{ $record->cpd_credits ?? '—' }}</strong></div>
        </div>
        <div class="cb-card">
            <h3>Tips</h3>
            <ul style="margin:0;padding-left:18px;font-size:13.5px;line-height:1.6;color:#4A5A6E">
                <li>Drag <strong>☰</strong> handles to reorder sections and lessons, or move lessons between sections.</li>
                <li>Click any title to rename it inline.</li>
                <li><strong>Edit</strong> a lesson to add video, content, materials, drip schedule, timer or assignment.</li>
                <li>The <span class="cb-chip gold">Preview</span> eye toggles free preview for non-enrolled visitors.</li>
            </ul>
        </div>
    </aside>
</div>
</x-filament-panels::page>
