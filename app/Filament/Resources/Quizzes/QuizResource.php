<?php

namespace App\Filament\Resources\Quizzes;

use App\Filament\Resources\Quizzes\Pages\CreateQuiz;
use App\Filament\Resources\Quizzes\Pages\EditQuiz;
use App\Filament\Resources\Quizzes\Pages\ListQuizzes;
use App\Filament\Resources\Quizzes\RelationManagers\QuestionsRelationManager;
use App\Filament\Support\Fields;
use App\Models\CourseSection;
use App\Models\Lesson;
use App\Models\Quiz;
use BackedEnum;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;

class QuizResource extends Resource
{
    protected static ?string $model = Quiz::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedQuestionMarkCircle;

    protected static string|\UnitEnum|null $navigationGroup = 'Learning';

    protected static ?int $navigationSort = 3;

    protected static ?string $recordTitleAttribute = 'title';

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(3)->components([
            Section::make('Quiz')->columnSpan(2)->schema([
                Fields::title(),
                TextInput::make('slug')->required()->rule('alpha_dash'),
                Textarea::make('description')->label('Instructions shown before starting')->rows(3),
            ]),
            Section::make('Placement')->columnSpan(1)->schema([
                Select::make('course_id')->relationship('course', 'title')->required()->searchable()->preload()->live(),
                Select::make('section_id')->label('Section')->options(fn (Get $get) => CourseSection::where('course_id', $get('course_id'))->orderBy('sort')->pluck('title', 'id'))->placeholder('—'),
                Select::make('lesson_id')->label('After lesson')->options(fn (Get $get) => Lesson::where('course_id', $get('course_id'))->orderBy('sort')->pluck('title', 'id'))->placeholder('Section / final quiz'),
            ]),
            Section::make('Rules')->icon(Heroicon::OutlinedAdjustmentsHorizontal)->columnSpanFull()->columns(4)->schema([
                TextInput::make('pass_percent')->label('Pass mark')->numeric()->suffix('%')->default(70)->required()->minValue(0)->maxValue(100),
                TextInput::make('time_limit_seconds')->label('Time limit')->numeric()->suffix('seconds')->helperText('Blank = untimed. Auto-submits at zero.'),
                TextInput::make('max_attempts')->numeric()->helperText('Blank = unlimited'),
                TextInput::make('retake_cooldown_hours')->label('Retake cooldown')->numeric()->suffix('hours'),
                TextInput::make('question_limit')->label('Questions per attempt')->numeric()->helperText('Draw a random subset (question pool).'),
                Toggle::make('partial_credit')->label('Part marks')->inline(false)
                    ->helperText('For questions with several answers: part of the points for each right answer, less part for each wrong one.'),
                Toggle::make('randomise_questions')->label('Shuffle questions')->inline(false),
                Toggle::make('randomise_answers')->label('Shuffle answers')->inline(false),
                Toggle::make('required_for_completion')->label('Must pass to complete')->default(true)->inline(false),
                Toggle::make('show_feedback')->label('Show per-question feedback')->default(true)->inline(false),
                Toggle::make('show_correct_answers')->label('Reveal correct answers')->inline(false),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn ($query) => $query->with('course')->withCount(['questions', 'attempts']))
            ->columns([
                TextColumn::make('title')->searchable()->weight('semibold'),
                TextColumn::make('course.title')->label('Programme')->wrap()->searchable(),
                TextColumn::make('questions_count')->label('Questions')->alignCenter(),
                TextColumn::make('pass_percent')->label('Pass')->suffix('%')->alignCenter(),
                TextColumn::make('attempts_count')->label('Attempts')->alignCenter(),
            ])
            ->filters([SelectFilter::make('course')->relationship('course', 'title')->searchable()->preload()])
            ->recordActions([EditAction::make()]);
    }

    public static function getRelations(): array
    {
        return [QuestionsRelationManager::class];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListQuizzes::route('/'),
            'create' => CreateQuiz::route('/create'),
            'edit' => EditQuiz::route('/{record}/edit'),
        ];
    }
}
