<?php

namespace App\Filament\Candidacy\Resources\Cohorts;

use App\Filament\Candidacy\Resources\Cohorts\Pages\ManageCohorts;
use App\Filament\Candidacy\Resources\SetupResource;
use App\Models\Candidacy\Cohort;
use BackedEnum;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;

/** Intake groups, each with the Council rules version that applies to it. New intake forms join the first active cohort that is open for intake. */
class CohortResource extends SetupResource
{
    protected static ?string $model = Cohort::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedUserGroup;

    protected static ?string $modelLabel = 'cohort';

    protected static ?string $pluralModelLabel = 'cohorts';

    protected static ?string $navigationLabel = 'Cohorts';

    protected static ?int $navigationSort = 7;

    protected static string $liveColumn = 'status';

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(2)->components([
            TextInput::make('name')->required()->maxLength(190),
            TextInput::make('rules_version')->label('Council rules version')->maxLength(190)->placeholder('June 2025 rules baseline')->helperText('Activate a revised requirement after Council confirmation, for the cohorts it applies to.'),
            DatePicker::make('starts_on')->native(false)->displayFormat('d/m/Y'),
            DatePicker::make('ends_on')->native(false)->displayFormat('d/m/Y'),
            Toggle::make('intake_open')->label('Open for new intake forms')->default(true),
            Select::make('status')->options(['active' => 'Active', 'draft' => 'Draft', 'closed' => 'Closed'])->default('active')->required()->native(false),
            Textarea::make('notes')->rows(2)->columnSpanFull(),
        ]);
    }

    protected static function columns(): array
    {
        return [
            TextColumn::make('name')->weight('semibold'),
            TextColumn::make('rules_version')->label('Rules version')->placeholder('—'),
            TextColumn::make('candidates_count')->counts('candidates')->label('Candidates'),
            TextColumn::make('intake_open')->label('Intake')->formatStateUsing(fn ($state) => $state ? 'Open' : 'Closed'),
        ];
    }

    public static function getPages(): array
    {
        return ['index' => ManageCohorts::route('/')];
    }
}
