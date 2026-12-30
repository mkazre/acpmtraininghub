<?php

namespace App\Filament\Candidacy\Resources\Modules;

use App\Filament\Candidacy\Resources\Modules\Pages\ManageModules;
use App\Filament\Candidacy\Resources\SetupResource;
use App\Models\Candidacy\Competency;
use App\Models\Candidacy\Module;
use BackedEnum;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;

/** Learning modules, such as Form 04 Section A (SACPCMP) and Section B (international PMI), optionally linked to a programme on the Training Hub. */
class ModuleResource extends SetupResource
{
    protected static ?string $model = Module::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedBookOpen;

    protected static ?string $modelLabel = 'learning module';

    protected static ?string $pluralModelLabel = 'learning modules';

    protected static ?string $navigationLabel = 'Learning modules';

    protected static ?int $navigationSort = 6;

    protected static string $liveColumn = 'is_active';

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(2)->components([
            Select::make('track_id')->label('Track')->relationship('track', 'title')->native(false),
            TextInput::make('section')->maxLength(60)->placeholder('Section A'),
            TextInput::make('title')->required()->maxLength(190)->columnSpanFull(),
            Textarea::make('description')->rows(3)->columnSpanFull(),
            Select::make('course_id')->label('Programme on the Training Hub')->relationship('course', 'title')->searchable()->preload()->columnSpanFull(),
            Select::make('competency_ids')->label('Competency areas it supports')->multiple()->options(fn () => Competency::ordered()->get()->mapWithKeys(fn ($c) => [$c->id => $c->label()]))->columnSpanFull(),
            Toggle::make('is_active')->label('Active')->default(true),
        ]);
    }

    protected static function columns(): array
    {
        return [
            TextColumn::make('section')->placeholder('—'),
            TextColumn::make('title')->weight('semibold')->wrap()->searchable(),
            TextColumn::make('track.title')->label('Track')->placeholder('—'),
            TextColumn::make('course.title')->label('Programme')->placeholder('—')->wrap(),
        ];
    }

    public static function getPages(): array
    {
        return ['index' => ManageModules::route('/')];
    }
}
