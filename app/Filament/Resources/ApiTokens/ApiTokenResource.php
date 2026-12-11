<?php

namespace App\Filament\Resources\ApiTokens;

use App\Filament\Resources\ApiTokens\Pages\ManageApiTokens;
use App\Models\ApiToken;
use BackedEnum;
use Filament\Actions\DeleteAction;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class ApiTokenResource extends Resource
{
    protected static ?string $model = ApiToken::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedKey;

    protected static string|\UnitEnum|null $navigationGroup = 'System';

    protected static ?string $navigationLabel = 'API tokens';

    protected static ?int $navigationSort = 4;

    public static function table(Table $table): Table
    {
        return $table->columns([
            TextColumn::make('name')->weight('semibold'),
            TextColumn::make('user.name')->label('Owner'),
            TextColumn::make('abilities')->badge()->color('gray'),
            TextColumn::make('last_used_at')->since()->placeholder('Never'),
            TextColumn::make('expires_at')->date('j M Y')->placeholder('Never'),
        ])->recordActions([DeleteAction::make()->label('Revoke')]);
    }

    public static function getPages(): array
    {
        return ['index' => ManageApiTokens::route('/')];
    }
}
