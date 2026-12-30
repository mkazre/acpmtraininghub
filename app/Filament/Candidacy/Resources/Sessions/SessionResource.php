<?php

namespace App\Filament\Candidacy\Resources\Sessions;

use App\Filament\Candidacy\Concerns\CandidacyStaff;
use App\Filament\Candidacy\Resources\Sessions\Pages\EditSession;
use App\Filament\Candidacy\Resources\Sessions\Pages\ListSessions;
use App\Filament\Candidacy\Resources\Sessions\RelationManagers\AttendanceRelationManager;
use App\Models\Candidacy\Session;
use BackedEnum;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Actions\ReplicateAction;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;

/** The Track 3 and 4 calendar: Mentorship Hour and Value-Chain Masterclass sessions, with attendance and outputs. */
class SessionResource extends Resource
{
    use CandidacyStaff;

    protected static ?string $model = Session::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCalendarDays;

    protected static string|\UnitEnum|null $navigationGroup = 'Structured Candidacy';

    protected static ?string $modelLabel = 'track session';

    protected static ?string $navigationLabel = 'Track sessions';

    protected static ?int $navigationSort = 3;

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(2)->components([
            TextInput::make('title')->required()->maxLength(190)->columnSpanFull(),
            Select::make('track_id')->label('Track')->relationship('track', 'title', fn ($query) => $query->where('has_sessions', true))->required()->native(false),
            Select::make('cohort_id')->label('Cohort')->relationship('cohort', 'name')->placeholder('All cohorts')->native(false),
            DateTimePicker::make('starts_at')->label('Starts')->required()->seconds(false)->native(false)->displayFormat('d/m/Y H:i'),
            DateTimePicker::make('ends_at')->label('Ends')->seconds(false)->native(false)->displayFormat('d/m/Y H:i')->after('starts_at'),
            Select::make('value_chain')->label('Value chain')->options(array_combine(Session::VALUE_CHAINS, Session::VALUE_CHAINS))->native(false),
            TextInput::make('facilitator')->maxLength(190),
            TextInput::make('location')->label('Venue or online link')->maxLength(190)->columnSpanFull(),
            Textarea::make('description')->rows(3)->columnSpanFull(),
            TextInput::make('exercise')->label('Exercise or case output expected')->maxLength(250)->columnSpanFull(),
            TextInput::make('cpd_reference')->label('Activity validation or CPD claim details')->maxLength(190)->columnSpanFull(),
            Select::make('status')->options(['draft' => 'Draft', 'published' => 'Published to candidates', 'cancelled' => 'Cancelled'])->default('draft')->required()->native(false),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table->defaultSort('starts_at')
            ->columns([
                TextColumn::make('starts_at')->label('When')->dateTime('D j M Y, H:i')->sortable(),
                TextColumn::make('title')->weight('semibold')->wrap()->searchable()->description(fn ($record) => $record->value_chain),
                TextColumn::make('track.title')->label('Track'),
                TextColumn::make('cohort.name')->label('Cohort')->placeholder('All'),
                TextColumn::make('attendance_count')->counts('attendance')->label('Assigned'),
                TextColumn::make('status')->badge()->color(fn ($state) => match ($state) {
                    'published' => 'success', 'cancelled' => 'danger', default => 'gray'
                }),
            ])
            ->filters([
                SelectFilter::make('track_id')->label('Track')->relationship('track', 'title'),
                SelectFilter::make('cohort_id')->label('Cohort')->relationship('cohort', 'name'),
                SelectFilter::make('status')->options(['draft' => 'Draft', 'published' => 'Published', 'cancelled' => 'Cancelled']),
            ])
            ->recordActions([EditAction::make(), ReplicateAction::make()->label('Duplicate')->color('gray')
                ->mutateRecordDataUsing(fn (array $data) => ['title' => $data['title'], 'status' => 'draft'] + $data), DeleteAction::make()]);
    }

    public static function getRelations(): array
    {
        return [AttendanceRelationManager::class];
    }

    public static function getPages(): array
    {
        return ['index' => ListSessions::route('/'), 'edit' => EditSession::route('/{record}/edit')];
    }
}
