<?php

namespace App\Filament\Resources\Users\Pages;

use App\Filament\Resources\Users\UserResource;
use App\Support\AlertHooks;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;
use Filament\Support\Icons\Heroicon;

class EditUser extends EditRecord
{
    protected static string $resource = UserResource::class;

    protected function mutateFormDataBeforeSave(array $data): array
    {
        $data['name'] = trim(($data['first_name'] ?? '').' '.($data['last_name'] ?? '')) ?: $this->record->name;

        return $data;
    }

    private array $rolesBefore = [];

    protected function beforeSave(): void
    {
        $this->rolesBefore = $this->record->roles()->pluck('name')->all();
    }

    protected function afterSave(): void
    {
        AlertHooks::roles($this->record, $this->rolesBefore, $this->record->roles()->pluck('name')->all());
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('impersonate')->label('Log in as')->icon(Heroicon::OutlinedFingerPrint)->color('gray')
                ->visible(fn () => auth()->user()->hasRole('admin') && $this->record->id !== auth()->id())
                ->url(fn () => route('impersonate.start', $this->record)),
            UserResource::enrolAction(),
            DeleteAction::make(),
        ];
    }
}
