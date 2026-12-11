<?php

namespace App\Filament\Resources\Users\RelationManagers;

use App\Filament\Resources\Certificates\CertificateResource;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Table;

class CertificatesRelationManager extends RelationManager
{
    protected static string $relationship = 'certificates';

    public function table(Table $table): Table
    {
        return CertificateResource::table($table)->filters([])->toolbarActions([]);
    }
}
