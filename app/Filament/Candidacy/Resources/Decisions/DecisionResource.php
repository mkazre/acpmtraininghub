<?php

namespace App\Filament\Candidacy\Resources\Decisions;

use App\Filament\Candidacy\Resources\Decisions\Pages\ManageDecisions;
use App\Filament\Candidacy\Resources\SetupResource;
use App\Models\Candidacy\Decision;
use BackedEnum;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;

/** The decisions ACPM can record after reviewing the intake form, and what each sets in motion. */
class DecisionResource extends SetupResource
{
    protected static ?string $model = Decision::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedScale;

    protected static ?string $modelLabel = 'intake decision';

    protected static ?string $pluralModelLabel = 'intake decisions';

    protected static ?string $navigationLabel = 'Intake decisions';

    protected static ?int $navigationSort = 3;

    protected static string $liveColumn = 'is_active';

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(2)->components([
            TextInput::make('label')->required()->maxLength(190),
            Select::make('effect')->label('What it does')->options(Decision::EFFECTS)->required()->native(false),
            TextInput::make('next_action')->label('Next action it opens')->maxLength(250)->columnSpanFull(),
            Select::make('owner')->label('Owner of that action')->options(['candidate' => 'Candidate', 'coordinator' => 'ACPM coordinator', 'mentor' => 'Mentor', 'supervisor' => 'Workplace supervisor', 'council' => 'Council'])->required()->native(false),
            TextInput::make('due_days')->label('Due after (days)')->numeric()->minValue(0),
            Textarea::make('candidate_message')->label('Message to the candidate')->rows(3)->columnSpanFull()->helperText('Sent by email and shown on My candidacy. The coordinator\'s note is added below it.'),
            Toggle::make('reopen_intake')->label('The candidate updates and resubmits the intake form'),
            Toggle::make('is_active')->label('Active')->default(true),
        ]);
    }

    protected static function columns(): array
    {
        return [
            TextColumn::make('label')->weight('semibold'),
            TextColumn::make('effect')->formatStateUsing(fn ($state) => Decision::EFFECTS[$state] ?? $state)->wrap(),
            TextColumn::make('next_action')->wrap(),
        ];
    }

    public static function getPages(): array
    {
        return ['index' => ManageDecisions::route('/')];
    }
}
