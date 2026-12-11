<?php

namespace App\Filament\Resources\ContentAccessLogs\Pages;

use App\Filament\Resources\ContentAccessLogs\ContentAccessLogResource;
use Filament\Resources\Pages\ListRecords;

class ListContentAccessLogs extends ListRecords
{
    protected static string $resource = ContentAccessLogResource::class;

    protected function getHeaderActions(): array
    {
        return [];
    }
}
