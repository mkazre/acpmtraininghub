<?php

namespace App\Filament\Resources\LiveSessions;

use App\Filament\Resources\LiveSessions\Pages\CreateLiveSession;
use App\Filament\Resources\LiveSessions\Pages\EditLiveSession;
use App\Filament\Resources\LiveSessions\Pages\ListLiveSessions;
use App\Filament\Resources\LiveSessions\RelationManagers\AttendanceRelationManager;
use App\Models\LiveSession;
use BackedEnum;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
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
            Select::make('course_id')->relationship('course', 'title')->searchable()->preload()->required()->hiddenOn(\Filament\Resources\RelationManagers\RelationManager::class),
            TextInput::make('title')->required(),
            DateTimePicker::make('starts_at')->required()->native(false)->seconds(false),
            DateTimePicker::make('ends_at')->native(false)->seconds(false)->after('starts_at'),
            TextInput::make('join_url')->label('Join link (Teams / Zoom)')->url(),
            TextInput::make('venue')->placeholder('Online'),
            TextInput::make('cpd_credits')->label('CPD credits for attending')->numeric()->step('0.5'),
            TextInput::make('min_attendance_minutes')->label('Minimum minutes to earn CPD')->numeric(),
            TextInput::make('recording_url')->label('Recording URL (after the session)')->url()->columnSpanFull(),
            Textarea::make('description')->rows(3)->columnSpanFull(),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('starts_at', 'desc')
            ->modifyQueryUsing(fn ($query) => $query->with('course')->withCount('attendance'))
            ->columns([
                TextColumn::make('title')->searchable()->weight('semibold')->description(fn ($record) => $record->course?->title),
                TextColumn::make('starts_at')->dateTime('D j M Y, H:i')->sortable(),
                TextColumn::make('venue')->placeholder('Online'),
                TextColumn::make('cpd_credits')->label('CPD'),
                TextColumn::make('attendance_count')->label('Attended'),
            ])
            ->filters([TernaryFilter::make('upcoming')->queries(true: fn ($query) => $query->where('starts_at', '>=', now()), false: fn ($query) => $query->where('starts_at', '<', now()))])
            ->recordActions([EditAction::make()]);
    }

    public static function getRelations(): array
    {
        return [AttendanceRelationManager::class];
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
