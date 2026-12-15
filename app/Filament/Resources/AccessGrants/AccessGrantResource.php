<?php

namespace App\Filament\Resources\AccessGrants;

use App\Filament\Resources\AccessGrants\Pages\ManageAccessGrants;
use App\Filament\Support\GrantTable;
use App\Models\AccessGrant;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;

class AccessGrantResource extends Resource
{
    protected static ?string $model = AccessGrant::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedKey;

    protected static string|\UnitEnum|null $navigationGroup = 'Learners';

    protected static ?string $navigationLabel = 'Programme access';

    protected static ?string $modelLabel = 'programme access';

    protected static ?string $pluralModelLabel = 'programme access';

    protected static ?string $slug = 'programme-access';

    protected static ?int $navigationSort = 2;

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('created_at', 'desc')
            ->modifyQueryUsing(fn ($query) => $query->with(['user', 'company', 'uses.course'])->withCount('uses'))
            ->columns(GrantTable::columns())
            ->filters([
                TernaryFilter::make('company_id')->label('From a company')->nullable(),
                Filter::make('usable')->label('Active only')->query(fn ($query) => $query->usable()),
            ])
            ->recordActions([GrantTable::revoke()])
            ->emptyStateHeading('Nobody has been given a choice of programmes yet')
            ->emptyStateDescription('Use "Give access" to let people take all programmes, programmes in a category, or a number of programmes of their choice.');
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function getPages(): array
    {
        return ['index' => ManageAccessGrants::route('/')];
    }
}
