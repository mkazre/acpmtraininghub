<?php

namespace App\Filament\Resources\Companies\RelationManagers;

use App\Filament\Support\GrantTable;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Table;

class GrantsRelationManager extends RelationManager
{
    protected static string $relationship = 'grants';

    protected static ?string $title = 'Tokens given out';

    public function table(Table $table): Table
    {
        return $table->defaultSort('created_at', 'desc')
            ->modifyQueryUsing(fn ($query) => $query->with(['user', 'company', 'uses.course'])->withCount('uses'))
            ->columns(GrantTable::columns())->recordActions([GrantTable::revoke()]);
    }
}
