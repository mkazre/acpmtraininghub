<?php

namespace App\Filament\Resources\Pages\Pages;

use App\Support\VisualBuilder;
use App\Filament\Resources\Pages\PageResource;
use Filament\Resources\Pages\CreateRecord;

class CreatePage extends CreateRecord
{
    protected static string $resource = PageResource::class;

    protected function mutateFormDataBeforeCreate(array $data): array
    {
        $data['author_id'] = auth()->id();

        return $data;
    }

    protected function getRedirectUrl(): string
    {
        return $this->record->layout === 'builder'
            ? VisualBuilder::urlFor('page', $this->record->id)
            : $this->getResource()::getUrl('edit', ['record' => $this->record]);
    }
}
