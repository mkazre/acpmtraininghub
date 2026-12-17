<?php

namespace App\Filament\Resources\StaffAlerts\Pages;

use App\Filament\Pages\StaffNotifications;
use App\Filament\Resources\StaffAlerts\StaffAlertResource;
use Filament\Actions\Action;
use Filament\Resources\Pages\ListRecords;
use Filament\Support\Icons\Heroicon;

class ListStaffAlerts extends ListRecords
{
    protected static string $resource = StaffAlertResource::class;

    protected function getHeaderActions(): array
    {
        return [Action::make('choose')->label('Choose who gets what')->icon(Heroicon::OutlinedBellAlert)->url(StaffNotifications::getUrl())];
    }
}
