<?php

namespace App\Filament\Resources\CpdEntries\Pages;

use App\Filament\Resources\CpdEntries\CpdEntryResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;

class ManageCpdEntries extends ManageRecords
{
    protected static string $resource = CpdEntryResource::class;

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()];
    }
}
