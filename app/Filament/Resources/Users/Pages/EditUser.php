<?php

namespace App\Filament\Resources\Users\Pages;

use App\Filament\Resources\Users\UserResource;
use App\Support\AlertHooks;
use App\Support\IdNumber;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\HtmlString;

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
            Action::make('idNumber')->label('ID number')->icon(Heroicon::OutlinedLockClosed)->color('gray')->modalWidth('md')->modalSubmitAction(false)->modalCancelActionLabel('Close')
                ->visible(fn () => auth()->user()->hasRole('admin') && $this->record->idNumber())
                ->modalDescription('Only admins and the person themselves can see this. Each time an admin opens this window is recorded in the activity log.')
                ->modalContent(function () {
                    IdNumber::log($this->record);

                    return new HtmlString('<p style="margin:0;font-size:22px;font-weight:700;letter-spacing:.05em">'.e($this->record->idNumber()).'</p>');
                }),
            UserResource::enrolAction(),
            DeleteAction::make(),
        ];
    }
}
