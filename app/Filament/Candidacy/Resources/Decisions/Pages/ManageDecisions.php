<?php

namespace App\Filament\Candidacy\Resources\Decisions\Pages;

use App\Filament\Candidacy\Resources\Decisions\DecisionResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;

class ManageDecisions extends ManageRecords
{
    protected static string $resource = DecisionResource::class;

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()->slideOver()];
    }
}
