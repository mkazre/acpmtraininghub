<?php

namespace App\Filament\Resources\Users\RelationManagers;

use App\Filament\Resources\CpdEntries\CpdEntryResource;
use Filament\Actions\CreateAction;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Schema;
use Filament\Tables\Table;

class CpdEntriesRelationManager extends RelationManager
{
    protected static string $relationship = 'cpdEntries';

    protected static ?string $title = 'CPD ledger';

    public function form(Schema $schema): Schema
    {
        return CpdEntryResource::form($schema);
    }

    public function table(Table $table): Table
    {
        return CpdEntryResource::table($table)->filters([])
            ->headerActions([CreateAction::make()])
            ->recordActions([EditAction::make(), DeleteAction::make()]);
    }
}
