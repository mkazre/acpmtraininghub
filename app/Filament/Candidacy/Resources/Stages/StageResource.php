<?php

namespace App\Filament\Candidacy\Resources\Stages;

use App\Filament\Candidacy\Resources\SetupResource;
use App\Filament\Candidacy\Resources\Stages\Pages\ManageStages;
use App\Models\Candidacy\Stage;
use App\Models\Candidate;
use BackedEnum;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;

/** The stages of the candidate pathway, in order. Each stage says what marks it as done; the current stage follows from that. */
class StageResource extends SetupResource
{
    protected static ?string $model = Stage::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedMapPin;

    protected static ?string $modelLabel = 'stage';

    protected static ?string $pluralModelLabel = 'stages';

    protected static ?string $navigationLabel = 'Stages';

    protected static ?int $navigationSort = 1;

    protected static string $liveColumn = 'is_active';

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(2)->components([
            TextInput::make('title')->required()->maxLength(190)->helperText('E.g. 3. Baseline and agreed plan'),
            TextInput::make('short_title')->label('Short name')->maxLength(40)->helperText('Shown on the stage timeline. E.g. Plan'),
            Select::make('completes_when')->label('The stage is done when')->options(Stage::COMPLETES_WHEN)->required()->native(false)->columnSpanFull(),
            Textarea::make('description')->label('What the candidate sees')->rows(3)->columnSpanFull(),
            Textarea::make('staff_guidance')->label('Action and accountability (for ACPM)')->rows(3)->columnSpanFull(),
            TextInput::make('records')->label('Applicable form or record')->maxLength(250)->columnSpanFull(),
            Textarea::make('exit_decision')->label('Exit decision')->rows(2)->columnSpanFull(),
            Toggle::make('is_active')->label('Active')->default(true)->helperText('Draft stages are left out of the pathway.'),
        ]);
    }

    protected static function columns(): array
    {
        return [
            TextColumn::make('title')->weight('semibold')->description(fn ($record) => $record->records)->wrap(),
            TextColumn::make('completes_when')->label('Done when')->formatStateUsing(fn ($state) => Stage::COMPLETES_WHEN[$state] ?? $state)->wrap(),
            TextColumn::make('candidates_count')->label('Candidates here')->state(fn ($record) => Candidate::open()->where('stage_id', $record->id)->count()),
        ];
    }

    public static function getPages(): array
    {
        return ['index' => ManageStages::route('/')];
    }
}
