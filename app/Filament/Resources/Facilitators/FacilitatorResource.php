<?php

namespace App\Filament\Resources\Facilitators;

use App\Filament\Resources\Facilitators\Pages\ManageFacilitators;
use App\Filament\Support\Fields;
use App\Models\Facilitator;
use BackedEnum;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\ImageColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class FacilitatorResource extends Resource
{
    protected static ?string $model = Facilitator::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedPresentationChartBar;

    protected static string|\UnitEnum|null $navigationGroup = 'Learning';

    protected static ?int $navigationSort = 6;

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(2)->components([
            TextInput::make('name')->required(),
            TextInput::make('title')->label('Job title / credentials'),
            Textarea::make('bio')->rows(5)->columnSpanFull(),
            Fields::image('photo', 'Photo', 'facilitators')->avatar(),
            Select::make('user_id')->label('Linked user account')->relationship('user', 'name')->searchable()->helperText('Lets the facilitator grade assignments and mark attendance.'),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table->columns([
            ImageColumn::make('photo')->disk('public')->circular()->label(''),
            TextColumn::make('name')->searchable()->weight('semibold')->description(fn ($record) => $record->title),
            TextColumn::make('courses_count')->counts('courses')->label('Programmes'),
        ])->recordActions([EditAction::make(), DeleteAction::make()]);
    }

    public static function getPages(): array
    {
        return ['index' => ManageFacilitators::route('/')];
    }
}
