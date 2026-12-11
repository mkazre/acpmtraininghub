<?php

namespace App\Filament\Resources\Facilitators\Pages;

use App\Filament\Resources\Facilitators\FacilitatorResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;

class ManageFacilitators extends ManageRecords
{
    protected static string $resource = FacilitatorResource::class;

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()];
    }
}
