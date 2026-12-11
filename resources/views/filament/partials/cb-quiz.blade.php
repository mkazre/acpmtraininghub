<div class="cb-item" wire:key="quiz-{{ $q->id }}" style="border-left:3px solid #A29061">
    <div class="cb-row">
        <span class="cb-ico quiz"><x-filament::icon icon="heroicon-m-question-mark-circle" class="h-4 w-4" /></span>
        <span style="flex:1;font-weight:600;font-size:14px">{{ $q->title }}</span>
        <span class="cb-meta">
            <span class="cb-chip gold">Quiz</span>
            {{ $q->questions_count ?? $q->questions()->count() }} questions · pass {{ $q->pass_percent }}%
            @if($q->time_limit_seconds) · {{ round($q->time_limit_seconds / 60) }} min @endif
        </span>
        <a class="cb-btn" href="{{ \App\Filament\Resources\Quizzes\QuizResource::getUrl('edit', ['record' => $q]) }}"><x-filament::icon icon="heroicon-m-pencil-square" class="h-4 w-4" /> Questions</a>
        <button type="button" class="cb-btn danger" wire:click="deleteQuiz({{ $q->id }})" wire:confirm="Delete this quiz, its questions and all attempts?"><x-filament::icon icon="heroicon-m-trash" class="h-4 w-4" /></button>
    </div>
</div>
