<?php

namespace App\Filament\Resources\Pages\Pages;

use App\Support\VisualBuilder;
use App\Filament\Resources\Pages\PageResource;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;
use Filament\Support\Icons\Heroicon;

class EditPage extends EditRecord
{
    protected static string $resource = PageResource::class;

    protected function afterSave(): void
    {
        if ($this->record->layout === 'rich') {
            $this->record->snapshot('Saved');
        }
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('design')->label('Visual builder')->icon(Heroicon::OutlinedPaintBrush)->color('warning')
                ->visible(fn () => $this->record->layout === 'builder')
                ->url(fn () => VisualBuilder::urlFor('page', $this->record->id)),
            Action::make('view')->label('View')->icon(Heroicon::OutlinedArrowTopRightOnSquare)->color('gray')
                ->url(fn () => $this->record->url, shouldOpenInNewTab: true),
            DeleteAction::make(),
        ];
    }
}
