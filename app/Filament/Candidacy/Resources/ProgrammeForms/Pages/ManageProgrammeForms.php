<?php

namespace App\Filament\Candidacy\Resources\ProgrammeForms\Pages;

use App\Filament\Candidacy\Resources\ProgrammeForms\ProgrammeFormResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;

class ManageProgrammeForms extends ManageRecords
{
    protected static string $resource = ProgrammeFormResource::class;

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()->slideOver()];
    }
}
