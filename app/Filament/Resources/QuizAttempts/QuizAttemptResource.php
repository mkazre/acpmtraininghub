<?php

namespace App\Filament\Resources\QuizAttempts;

use App\Filament\Resources\QuizAttempts\Pages\ListQuizAttempts;
use App\Models\Question;
use App\Models\QuizAttempt;
use App\Services\QuizGrader;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Text;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Support\HtmlString;

class QuizAttemptResource extends Resource
{
    protected static ?string $model = QuizAttempt::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedPencil;

    protected static string|\UnitEnum|null $navigationGroup = 'Learners';

    protected static ?string $navigationLabel = 'Quiz attempts';

    protected static ?int $navigationSort = 7;

    public static function getNavigationBadge(): ?string
    {
        return QuizAttempt::where('status', 'pending_review')->count() ?: null;
    }

    public static function getNavigationBadgeColor(): ?string
    {
        return 'warning';
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('submitted_at', 'desc')
            ->modifyQueryUsing(fn ($query) => $query->with(['user', 'quiz.course'])->whereNotNull('submitted_at'))
            ->columns([
                TextColumn::make('user.name')->label('Learner')->searchable(),
                TextColumn::make('quiz.title')->label('Quiz')->wrap()->description(fn ($record) => $record->quiz?->course?->title),
                TextColumn::make('percent')->label('Score')->suffix('%')->sortable(),
                IconColumn::make('passed')->boolean(),
                TextColumn::make('status')->badge()->formatStateUsing(fn ($state) => $state === 'pending_review' ? 'Needs grading' : ucfirst($state))
                    ->color(fn ($state) => $state === 'pending_review' ? 'warning' : 'gray'),
                TextColumn::make('submitted_at')->since()->sortable(),
            ])
            ->filters([
                SelectFilter::make('status')->options(['pending_review' => 'Needs grading', 'graded' => 'Graded']),
                SelectFilter::make('quiz')->relationship('quiz', 'title')->searchable()->preload(),
            ])
            ->recordActions([
                Action::make('grade')->label('Grade essays')->icon(Heroicon::OutlinedPencilSquare)->color('warning')
                    ->visible(fn (QuizAttempt $r) => $r->status === 'pending_review')
                    ->modalWidth('3xl')
                    ->schema(function (QuizAttempt $r) {
                        $pending = collect($r->results ?? [])->filter(fn ($x) => ! empty($x['pending']));

                        return Question::whereIn('id', $pending->keys())->get()->map(fn (Question $q) => Section::make(strip_tags($q->prompt))->schema([
                            Text::make(new HtmlString('<div style="white-space:pre-wrap;padding:12px;background:rgba(1,45,107,.05);border-left:3px solid #012D6B">'.e($r->answers[$q->id] ?? '(no answer)').'</div>')),
                            TextInput::make('grades.'.$q->id)->label('Points awarded')->numeric()->minValue(0)->maxValue($q->points)->suffix('/ '.$q->points)->required(),
                        ]))->all();
                    })
                    ->action(function (QuizAttempt $r, array $data, QuizGrader $grader) {
                        $grader->gradeManually($r, $data['grades'] ?? []);
                        Notification::make()->title('Graded. The learner has been notified.')->success()->send();
                    }),
            ]);
    }

    public static function getPages(): array
    {
        return ['index' => ListQuizAttempts::route('/')];
    }
}
