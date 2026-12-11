<?php

namespace App\Filament\Resources\Badges;

use App\Filament\Resources\Badges\Pages\ManageBadges;
use App\Models\Badge;
use BackedEnum;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class BadgeResource extends Resource
{
    protected static ?string $model = Badge::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedSparkles;

    protected static string|\UnitEnum|null $navigationGroup = 'Learners';

    protected static ?string $navigationLabel = 'Achievements';

    protected static ?int $navigationSort = 10;

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(2)->components([
            TextInput::make('name')->required(),
            TextInput::make('slug')->required()->rule('alpha_dash'),
            Select::make('rule')->options(Badge::RULES)->required(),
            TextInput::make('threshold')->numeric()->default(1),
            Select::make('icon')->options(['star' => 'Star', 'trophy' => 'Trophy', 'flame' => 'Flame', 'book' => 'Book', 'medal' => 'Medal', 'target' => 'Target', 'chat' => 'Chat'])->default('star'),
            Textarea::make('description')->rows(2)->columnSpanFull(),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table->columns([
            TextColumn::make('name')->weight('semibold')->description(fn ($record) => $record->description),
            TextColumn::make('rule')->formatStateUsing(fn ($state) => Badge::RULES[$state] ?? $state),
            TextColumn::make('threshold'),
            TextColumn::make('users_count')->counts('users')->label('Earned by'),
        ])->recordActions([EditAction::make(), DeleteAction::make()]);
    }

    public static function getPages(): array
    {
        return ['index' => ManageBadges::route('/')];
    }
}
