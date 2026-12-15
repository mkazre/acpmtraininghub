<?php

namespace App\Filament\Resources\AccessGrants\Pages;

use App\Filament\Resources\AccessGrants\AccessGrantResource;
use App\Filament\Support\AccessForm;
use Filament\Resources\Pages\ManageRecords;

class ManageAccessGrants extends ManageRecords
{
    protected static string $resource = AccessGrantResource::class;

    protected function getHeaderActions(): array
    {
        return [AccessForm::action()];
    }
}
