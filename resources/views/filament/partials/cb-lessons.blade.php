<div class="cb-list" x-sortable x-sortable-group="lessons" data-section="{{ $key }}" data-sortable-animation-duration="180"
     x-on:end.stop="$wire.placeLessons($event.to.dataset.section, $event.to.sortable.toArray())">
    @forelse($lessons as $l)
        <div class="cb-item" x-sortable-item="{{ $l->id }}" wire:key="lesson-{{ $l->id }}">
            <div class="cb-row">
                <span class="cb-handle" x-sortable-handle><x-filament::icon icon="heroicon-m-bars-3" class="h-5 w-5" /></span>
                <span class="cb-ico"><x-filament::icon :icon="$l->video_url ? 'heroicon-m-play' : 'heroicon-m-document-text'" class="h-4 w-4" /></span>
                <input class="cb-title" value="{{ $l->title }}" x-on:change="$wire.renameLesson({{ $l->id }}, $event.target.value)" aria-label="Lesson title">
                <span class="cb-meta">
                    @if($l->is_preview)<span class="cb-chip gold">Preview</span>@endif
                    @if($l->drip_type !== 'none')<span class="cb-chip">Drip</span>@endif
                    @if($l->assignment_enabled)<span class="cb-chip">Assignment</span>@endif
                    @if($l->timer_seconds)<span class="cb-chip">Timer</span>@endif
                    {{ $l->duration_label }}
                </span>
                <button type="button" class="cb-btn" wire:click="togglePreview({{ $l->id }})" title="Toggle free preview"><x-filament::icon :icon="$l->is_preview ? 'heroicon-m-eye' : 'heroicon-m-eye-slash'" class="h-4 w-4" /></button>
                <a class="cb-btn" href="{{ \App\Filament\Resources\Lessons\LessonResource::getUrl('edit', ['record' => $l]) }}"><x-filament::icon icon="heroicon-m-pencil-square" class="h-4 w-4" /> Edit</a>
                <button type="button" class="cb-btn" wire:click="addQuiz('lesson', {{ $l->id }})" title="Add a quiz after this lesson"><x-filament::icon icon="heroicon-m-question-mark-circle" class="h-4 w-4" /> Quiz</button>
                <button type="button" class="cb-btn danger" wire:click="deleteLesson({{ $l->id }})" wire:confirm="Delete “{{ $l->title }}” and its topics? Learner progress on it will be lost."><x-filament::icon icon="heroicon-m-trash" class="h-4 w-4" /></button>
            </div>
            <div class="cb-children">
                <div x-sortable x-on:end.stop="$wire.reorderTopics({{ $l->id }}, $event.target.sortable.toArray())" data-sortable-animation-duration="150" style="display:flex;flex-direction:column;gap:4px">
                    @foreach($l->topics as $t)
                        <div class="cb-child" x-sortable-item="{{ $t->id }}" wire:key="topic-{{ $t->id }}">
                            <span class="cb-handle" x-sortable-handle><x-filament::icon icon="heroicon-m-bars-2" class="h-4 w-4" /></span>
                            <span class="cb-ico topic"><x-filament::icon icon="heroicon-m-arrow-turn-down-right" class="h-4 w-4" /></span>
                            <input class="cb-title" style="font-weight:500;font-size:13.5px" value="{{ $t->title }}" x-on:change="$wire.renameTopic({{ $t->id }}, $event.target.value)" aria-label="Topic title">
                            <a class="cb-btn" href="{{ \App\Filament\Resources\Lessons\LessonResource::getUrl('edit', ['record' => $l]) }}?relation=0"><x-filament::icon icon="heroicon-m-pencil-square" class="h-4 w-4" /></a>
                            <button type="button" class="cb-btn danger" wire:click="deleteTopic({{ $t->id }})" wire:confirm="Delete this topic?"><x-filament::icon icon="heroicon-m-trash" class="h-4 w-4" /></button>
                        </div>
                    @endforeach
                </div>
                @foreach($l->quizzes as $q)
                    @include('filament.partials.cb-quiz', ['q' => $q])
                @endforeach
                <form wire:submit="addTopic({{ $l->id }})" class="cb-add small" style="border:0;padding:4px 0 0">
                    <input wire:model="newTopic.{{ $l->id }}" placeholder="+ Add topic to this lesson">
                </form>
            </div>
        </div>
    @empty
        <p class="cb-empty">Drop lessons here, or add one below.</p>
    @endforelse
</div>
<form wire:submit="addLesson('{{ $key }}')" class="cb-add">
    <input wire:model="newLesson.{{ $key }}" placeholder="New lesson title">
    <x-filament::button type="submit" size="sm" icon="heroicon-m-plus">Add lesson</x-filament::button>
</form>
