<?php

namespace App\Filament\Resources\Enrolments\Pages;

use App\Filament\Resources\Enrolments\EnrolmentResource;
use App\Filament\Support\AccessForm;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;

class ManageEnrolments extends ManageRecords
{
    protected static string $resource = EnrolmentResource::class;

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()->color('gray'), AccessForm::action()];
    }
}
