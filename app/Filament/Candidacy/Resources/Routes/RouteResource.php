<?php

namespace App\Filament\Candidacy\Resources\Routes;

use App\Filament\Candidacy\Resources\Routes\Pages\ManageRoutes;
use App\Filament\Candidacy\Resources\SetupResource;
use App\Models\Candidacy\Route;
use BackedEnum;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;

/** What happens next for each Council registration status (active, former, never registered, unsure, or any status ACPM adds). */
class RouteResource extends SetupResource
{
    protected static ?string $model = Route::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedArrowsRightLeft;

    protected static ?string $modelLabel = 'Council route';

    protected static ?string $pluralModelLabel = 'Council routes';

    protected static ?string $navigationLabel = 'Council routes';

    protected static ?int $navigationSort = 2;

    protected static string $liveColumn = 'is_active';

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(2)->components([
            TextInput::make('council_status')->label('Council status (as answered on the intake form)')->required()->maxLength(190)->helperText('Must match a choice on the intake form, e.g. Previously registered.'),
            TextInput::make('title')->label('Route name')->required()->maxLength(190),
            TextInput::make('next_action')->label('Next action')->required()->maxLength(250)->columnSpanFull(),
            Select::make('owner')->label('Owner of the next action')->options(['candidate' => 'Candidate', 'coordinator' => 'ACPM coordinator', 'mentor' => 'Mentor', 'supervisor' => 'Workplace supervisor', 'council' => 'Council'])->required()->native(false),
            TextInput::make('due_days')->label('Due after (days)')->numeric()->minValue(0),
            Textarea::make('description')->rows(2)->columnSpanFull(),
            Toggle::make('can_plan')->label('May plan development while registration is tracked')->default(true),
            Toggle::make('statutory_hold')->label('Hold statutory steps until the Council has given direction'),
            Toggle::make('is_active')->label('Active')->default(true),
        ]);
    }

    protected static function columns(): array
    {
        return [
            TextColumn::make('council_status')->label('Council status')->weight('semibold'),
            TextColumn::make('title')->label('Route'),
            TextColumn::make('next_action')->wrap(),
            TextColumn::make('due_days')->label('Days')->placeholder('—'),
        ];
    }

    public static function getPages(): array
    {
        return ['index' => ManageRoutes::route('/')];
    }
}
