<?php

namespace App\Filament\Resources\Menus\Pages;

use App\Filament\Resources\Menus\MenuResource;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;

class EditMenu extends EditRecord
{
    protected static string $resource = MenuResource::class;

    protected array $tree = [];

    protected function mutateFormDataBeforeFill(array $data): array
    {
        $data['tree'] = MenuResource::toTree($this->record);

        return $data;
    }

    protected function mutateFormDataBeforeSave(array $data): array
    {
        $this->tree = $data['tree'] ?? [];
        unset($data['tree']);

        return $data;
    }

    protected function afterSave(): void
    {
        MenuResource::saveTree($this->record, $this->tree);
    }

    protected function getHeaderActions(): array
    {
        return [DeleteAction::make()];
    }
}
