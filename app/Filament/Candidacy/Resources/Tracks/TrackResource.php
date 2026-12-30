<?php

namespace App\Filament\Candidacy\Resources\Tracks;

use App\Filament\Candidacy\Resources\SetupResource;
use App\Filament\Candidacy\Resources\Tracks\Pages\ManageTracks;
use App\Models\Candidacy\Track;
use BackedEnum;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;

/** The development tracks that run alongside workplace experience. */
class TrackResource extends SetupResource
{
    protected static ?string $model = Track::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedQueueList;

    protected static ?string $modelLabel = 'development track';

    protected static ?string $pluralModelLabel = 'development tracks';

    protected static ?string $navigationLabel = 'Development tracks';

    protected static ?int $navigationSort = 5;

    protected static string $liveColumn = 'is_active';

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(2)->components([
            TextInput::make('number')->label('Number or short name')->maxLength(40)->placeholder('Track 1'),
            TextInput::make('title')->required()->maxLength(190),
            Textarea::make('candidate_activity')->label('Candidate activity')->rows(3)->columnSpanFull(),
            Textarea::make('evidence_reviewer')->label('Evidence and reviewer')->rows(3)->columnSpanFull(),
            TextInput::make('schedule')->maxLength(190)->columnSpanFull()->placeholder('e.g. 2027 calendar, Thursdays 13h00–15h00 SAST'),
            Toggle::make('has_sessions')->label('Has sessions on the calendar'),
            Toggle::make('is_active')->label('Active')->default(true),
        ]);
    }

    protected static function columns(): array
    {
        return [
            TextColumn::make('number')->placeholder('—'),
            TextColumn::make('title')->weight('semibold')->description(fn ($record) => $record->schedule)->wrap(),
            TextColumn::make('modules_count')->counts('modules')->label('Modules'),
        ];
    }

    public static function getPages(): array
    {
        return ['index' => ManageTracks::route('/')];
    }
}
