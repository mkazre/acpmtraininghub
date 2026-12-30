<?php

namespace App\Filament\Candidacy\Resources\Competencies;

use App\Filament\Candidacy\Resources\Competencies\Pages\ManageCompetencies;
use App\Filament\Candidacy\Resources\SetupResource;
use App\Models\Candidacy\Competency;
use App\Models\Candidate;
use BackedEnum;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;

/** The shared competency areas candidates are assessed against, with category-specific activities for CM and CPM. */
class CompetencyResource extends SetupResource
{
    protected static ?string $model = Competency::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedAcademicCap;

    protected static ?string $modelLabel = 'competency area';

    protected static ?string $pluralModelLabel = 'competency areas';

    protected static ?string $navigationLabel = 'Competency areas';

    protected static ?int $navigationSort = 4;

    protected static string $liveColumn = 'is_active';

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(2)->components([
            TextInput::make('code')->maxLength(20),
            TextInput::make('title')->required()->maxLength(190),
            CheckboxList::make('streams')->label('Applies to')->options(Candidate::STREAMS)->columns(2)->columnSpanFull()->helperText('Leave both unticked to apply to everyone.'),
            Textarea::make('description')->rows(2)->columnSpanFull(),
            Textarea::make('cm_activities')->label('CM activities')->rows(4),
            Textarea::make('cpm_activities')->label('CPM activities')->rows(4),
            Toggle::make('is_active')->label('Active')->default(true),
        ]);
    }

    protected static function columns(): array
    {
        return [
            TextColumn::make('code')->placeholder('—'),
            TextColumn::make('title')->weight('semibold')->wrap()->searchable(),
            TextColumn::make('streams')->label('Applies to')->badge()->placeholder('Everyone'),
        ];
    }

    public static function getPages(): array
    {
        return ['index' => ManageCompetencies::route('/')];
    }
}
