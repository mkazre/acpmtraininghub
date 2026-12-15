<?php

namespace App\Filament\Resources\Users\RelationManagers;

use App\Filament\Support\AccessForm;
use App\Filament\Support\GrantTable;
use Filament\Actions\Action;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;

class AccessRelationManager extends RelationManager
{
    protected static string $relationship = 'accessGrants';

    protected static ?string $title = 'Access to choose from';

    public function table(Table $table): Table
    {
        return $table->defaultSort('created_at', 'desc')
            ->modifyQueryUsing(fn ($query) => $query->with(['company', 'uses.course'])->withCount('uses'))
            ->columns(GrantTable::columns(person: false))
            ->headerActions([
                Action::make('giveAccess')->label('Give access')->icon(Heroicon::OutlinedKey)->schema(AccessForm::access())
                    ->action(fn (array $data) => AccessForm::give([$this->getOwnerRecord()], $data)),
            ])
            ->recordActions([GrantTable::revoke()]);
    }
}
