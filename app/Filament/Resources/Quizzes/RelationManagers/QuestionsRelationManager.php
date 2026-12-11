<?php

namespace App\Filament\Resources\Quizzes\RelationManagers;

use App\Models\Question;
use App\Models\QuestionBank;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Actions\ReplicateAction;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\RichEditor;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Support\Facades\DB;

class QuestionsRelationManager extends RelationManager
{
    protected static string $relationship = 'questions';

    public static function questionForm(): array
    {
        $hasAnswers = fn (Get $get) => $get('type') !== 'essay';

        return [
            Select::make('type')->options(Question::TYPES)->required()->default('single')->live()->native(false),
            TextInput::make('points')->numeric()->default(1)->required(),
            RichEditor::make('prompt')->label('Question')->required()->columnSpanFull()->toolbarButtons(['bold', 'italic', 'underline', 'link', 'bulletList', 'orderedList']),
            Section::make(fn (Get $get) => match ($get('type')) {
                'free_text', 'fill_blank' => 'Accepted answers (case-insensitive)',
                'sorting' => 'Items in the CORRECT order (shuffled for learners)',
                'matching' => 'Pairs: item → its match',
                'true_false' => 'True / false options',
                default => 'Answer options',
            })->columnSpanFull()->visible($hasAnswers)->schema([
                Repeater::make('answers')->relationship()->orderColumn('sort')->hiddenLabel()->reorderable()
                    ->schema([
                        TextInput::make('text')->label(fn (Get $get) => $get('../../type') === 'matching' ? 'Item' : 'Answer')->required()->columnSpan(fn (Get $get) => in_array($get('../../type'), ['single', 'multiple', 'true_false']) ? 2 : 3),
                        Toggle::make('is_correct')->label('Correct')->inline(false)->visible(fn (Get $get) => in_array($get('../../type'), ['single', 'multiple', 'true_false'])),
                        TextInput::make('match_key')->label('Matches with')->required()->visible(fn (Get $get) => $get('../../type') === 'matching'),
                        TextInput::make('feedback')->label('Feedback if chosen')->columnSpanFull()->visible(fn (Get $get) => in_array($get('../../type'), ['single', 'multiple'])),
                    ])->columns(3)->defaultItems(2)->addActionLabel('Add answer')
                    ->default(fn (Get $get) => $get('type') === 'true_false' ? [['text' => 'True', 'is_correct' => true], ['text' => 'False', 'is_correct' => false]] : []),
            ]),
            Section::make('Feedback')->collapsible()->collapsed()->columns(2)->columnSpanFull()->schema([
                TextInput::make('correct_feedback')->label('When correct'),
                TextInput::make('incorrect_feedback')->label('When incorrect'),
                Textarea::make('explanation')->label('Explanation (shown after grading)')->columnSpanFull()->rows(2),
            ]),
            Select::make('question_bank_id')->label('Also file in question bank')->options(fn () => QuestionBank::pluck('name', 'id'))->placeholder('None'),
        ];
    }

    public function form(Schema $schema): Schema
    {
        return $schema->columns(2)->components(static::questionForm());
    }

    public static function syncSortPositions(Question $q): void
    {
        // For sorting questions the editor order IS the correct order.
        $q->answers()->update(['sort_position' => DB::raw('sort')]);
    }

    public function table(Table $table): Table
    {
        return $table
            ->reorderable('sort')
            ->defaultSort('sort')
            ->columns([
                TextColumn::make('sort')->label('#')->width('40px'),
                TextColumn::make('prompt')->html()->limit(110)->wrap(),
                TextColumn::make('type')->badge()->formatStateUsing(fn ($state) => Question::TYPES[$state] ?? $state)->color(fn ($state) => $state === 'essay' ? 'warning' : 'primary'),
                TextColumn::make('points')->alignCenter(),
            ])
            ->headerActions([
                CreateAction::make()->label('Add question')->slideOver()->after(fn (Question $record) => static::syncSortPositions($record)),
                Action::make('fromBank')->label('Import from bank')->icon(Heroicon::OutlinedRectangleStack)->color('gray')
                    ->visible(fn () => $this->getOwnerRecord() instanceof \App\Models\Quiz)
                    ->schema([
                        Select::make('bank')->options(fn () => QuestionBank::pluck('name', 'id'))->required()->live(),
                        TextInput::make('count')->label('How many (random)')->numeric()->helperText('Blank = all questions in the bank'),
                    ])
                    ->action(function (array $data) {
                        $quiz = $this->getOwnerRecord();
                        $src = Question::where('question_bank_id', $data['bank'])->where(fn ($w) => $w->whereNull('quiz_id')->orWhere('quiz_id', '!=', $quiz->id))->with('answers')->inRandomOrder()
                            ->when($data['count'] ?? null, fn ($q, $n) => $q->limit((int) $n))->get();
                        $sort = (int) $quiz->questions()->max('sort');
                        foreach ($src as $q) {
                            $copy = $q->replicate();
                            $copy->quiz_id = $quiz->id;
                            $copy->sort = ++$sort;
                            $copy->save();
                            foreach ($q->answers as $a) {
                                $copy->answers()->create($a->only('text', 'is_correct', 'match_key', 'sort_position', 'feedback', 'sort'));
                            }
                        }
                        Notification::make()->title($src->count().' question(s) imported')->success()->send();
                    }),
            ])
            ->recordActions([
                EditAction::make()->slideOver()->after(fn (Question $record) => static::syncSortPositions($record)),
                ReplicateAction::make()->label('Duplicate')->after(function (Question $replica, Question $record) {
                    foreach ($record->answers as $a) {
                        $replica->answers()->create($a->only('text', 'is_correct', 'match_key', 'sort_position', 'feedback', 'sort'));
                    }
                }),
                DeleteAction::make(),
            ]);
    }
}
