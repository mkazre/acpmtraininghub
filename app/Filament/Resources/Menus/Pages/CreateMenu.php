<?php

namespace App\Filament\Resources\Menus\Pages;

use App\Filament\Resources\Menus\MenuResource;
use Filament\Resources\Pages\CreateRecord;

class CreateMenu extends CreateRecord
{
    protected static string $resource = MenuResource::class;

    protected array $tree = [];

    protected function mutateFormDataBeforeCreate(array $data): array
    {
        $this->tree = $data['tree'] ?? [];
        unset($data['tree']);

        return $data;
    }

    protected function afterCreate(): void
    {
        MenuResource::saveTree($this->record, $this->tree);
    }
}
