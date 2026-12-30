<?php

namespace App\Filament\Resources\LiveSessions;

use App\Filament\Resources\Lessons\LessonResource;
use App\Filament\Resources\LiveSessions\Pages\CreateLiveSession;
use App\Filament\Resources\LiveSessions\Pages\EditLiveSession;
use App\Filament\Resources\LiveSessions\Pages\ListLiveSessions;
use App\Filament\Resources\LiveSessions\RelationManagers\AttendanceRelationManager;
use App\Filament\Resources\LiveSessions\RelationManagers\PresentersRelationManager;
use App\Models\Candidacy\Track;
use App\Models\LiveSession;
use App\Services\ProgrammeSessions;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;

class LiveSessionResource extends Resource
{
    protected static ?string $model = LiveSession::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedVideoCamera;

    protected static string|\UnitEnum|null $navigationGroup = 'Learning';

    protected static ?int $navigationSort = 7;

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(2)->components([
            Select::make('course_id')->relationship('course', 'title')->searchable()->preload()->required()->hiddenOn(RelationManager::class),
            TextInput::make('title')->required(),
            Select::make('status')->options(LiveSession::STATUSES)->default('scheduled')->required()->native(false)
                ->helperText('Cancelled sessions stay on record but leave the programme page and the candidates\' list.'),
            DateTimePicker::make('starts_at')->required()->native(false)->seconds(false),
            DateTimePicker::make('ends_at')->native(false)->seconds(false)->after('starts_at'),
            TextInput::make('join_url')->label('Join link (Teams / Zoom)')->url(),
            TextInput::make('venue')->placeholder('Online'),
            TextInput::make('cpd_credits')->label('CPD credits for attending')->numeric()->step('0.5'),
            TextInput::make('min_attendance_minutes')->label('Minimum minutes to earn CPD')->numeric(),
            TextInput::make('recording_url')->label('Recording URL (after the session)')->url()->columnSpanFull(),
            Textarea::make('description')->rows(3)->columnSpanFull(),
            Section::make('Topics and presenters')->columnSpanFull()->collapsible()->columns(2)
                ->description('For programmes of themed sessions, such as the Candidate Mentorship Hour.')->schema([
                    TextInput::make('topic_one')->label('First hour topic'),
                    TextInput::make('topic_two')->label('Second hour topic'),
                    TextInput::make('practice_area')->label('Practice area'),
                    TextInput::make('session_type')->label('Session type')->placeholder('e.g. Mentorship, Masterclass'),
                    Textarea::make('application')->label('Application or exercise')->rows(2)->columnSpanFull(),
                    TextInput::make('lead_profile')->label('Lead presenter profile wanted'),
                    TextInput::make('co_profile')->label('Co-presenter profile wanted'),
                    Textarea::make('cpd_mapping')->label('Competency / CPD mapping')->rows(2)->columnSpanFull(),
                    Toggle::make('accepts_presenters')->label('Open for presenters to choose')->default(true)->inline(false),
                    Select::make('candidacy_track_id')->label('Structured Candidacy track')->native(false)->placeholder('Not part of the candidacy plan')
                        ->options(fn () => Track::orderBy('sort')->get()->mapWithKeys(fn ($t) => [$t->id => 'Track '.$t->label()]))
                        ->helperText('When set, the session also shows in candidates\' Learning tab (if the programme\'s Sessions tab allows it).'),
                ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('starts_at', 'desc')
            ->modifyQueryUsing(fn ($query) => $query->with(['course', 'presenters'])->withCount('attendance'))
            ->columns([
                TextColumn::make('title')->searchable(['title', 'topic_one', 'topic_two'])->weight('semibold')->description(fn ($record) => $record->course?->title)->wrap(),
                TextColumn::make('starts_at')->dateTime('D j M Y, H:i')->sortable(),
                TextColumn::make('status')->badge()->formatStateUsing(fn ($state) => LiveSession::STATUSES[$state] ?? $state)->color(fn ($state) => $state === 'cancelled' ? 'danger' : 'gray'),
                TextColumn::make('presenters')->label('Presenters')->state(fn (LiveSession $record) => $record->presenters->where('status', '!=', 'cancelled')->map(fn ($p) => $p->name.($p->status === 'pending' ? ' (to review)' : ''))->implode(', ') ?: null)
                    ->placeholder(fn (LiveSession $record) => $record->accepts_presenters ? 'Open' : '—')->wrap()->toggleable(),
                TextColumn::make('venue')->placeholder('Online')->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('cpd_credits')->label('CPD'),
                TextColumn::make('attendance_count')->label('Attended'),
            ])
            ->filters([
                SelectFilter::make('course_id')->label('Programme')->relationship('course', 'title')->searchable()->preload(),
                SelectFilter::make('status')->options(LiveSession::STATUSES),
                TernaryFilter::make('presenters')->label('Presenters')->placeholder('All')->trueLabel('Has a presenter')->falseLabel('Still open')
                    ->queries(true: fn ($query) => $query->whereHas('presenters', fn ($p) => $p->where('status', '!=', 'cancelled')), false: fn ($query) => $query->whereDoesntHave('presenters', fn ($p) => $p->where('status', '!=', 'cancelled'))),
                TernaryFilter::make('upcoming')->queries(true: fn ($query) => $query->where('starts_at', '>=', now()), false: fn ($query) => $query->where('starts_at', '<', now())),
            ])
            ->recordActions([EditAction::make(), self::recordingAction()]);
    }

    /** Opens the lesson that holds a session's recording and slides, making it the first time. */
    public static function recordingAction(): Action
    {
        return Action::make('recording')->label('Recording and slides')->icon(Heroicon::OutlinedFilm)
            ->tooltip('Add the recording and slides. They open to the people the programme\'s Sessions tab allows, after the session.')
            ->action(fn (LiveSession $record) => redirect(LessonResource::getUrl('edit', ['record' => app(ProgrammeSessions::class)->recordingLesson($record)])));
    }

    public static function getRelations(): array
    {
        return [PresentersRelationManager::class, AttendanceRelationManager::class];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListLiveSessions::route('/'),
            'create' => CreateLiveSession::route('/create'),
            'edit' => EditLiveSession::route('/{record}/edit'),
        ];
    }
}
