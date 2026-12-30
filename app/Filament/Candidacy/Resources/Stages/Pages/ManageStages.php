<?php

namespace App\Filament\Candidacy\Resources\Stages\Pages;

use App\Filament\Candidacy\Resources\Stages\StageResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;

class ManageStages extends ManageRecords
{
    protected static string $resource = StageResource::class;

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()->slideOver()];
    }
}
