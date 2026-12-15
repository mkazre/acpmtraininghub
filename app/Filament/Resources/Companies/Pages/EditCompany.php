<?php

namespace App\Filament\Resources\Companies\Pages;

use App\Filament\Resources\Companies\CompanyResource;
use App\Models\Company;
use App\Services\CompanyService;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Forms\Components\Select;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\EditRecord;
use Filament\Support\Icons\Heroicon;

class EditCompany extends EditRecord
{
    protected static string $resource = CompanyResource::class;

    protected function afterSave(): void
    {
        $this->record->refresh()->contact && app(CompanyService::class)->addContact($this->record, $this->record->contact);
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('merge')->label('Merge a duplicate')->icon(Heroicon::OutlinedArrowsPointingIn)->color('gray')
                ->modalDescription('Moves the people and tokens of the duplicate into this company, then deletes the duplicate. This cannot be undone.')
                ->schema([Select::make('from')->label('Duplicate to merge into this one')->required()->searchable()
                    ->options(fn () => Company::whereKeyNot($this->record->id)->orderBy('name')->get()->mapWithKeys(fn ($c) => [$c->id => $c->name.($c->glueup_id ? ' (Glue Up)' : '')]))])
                ->action(function (array $data, CompanyService $svc) {
                    $svc->merge(Company::findOrFail($data['from']), $this->record);
                    Notification::make()->title('Merged')->success()->send();
                    $this->redirect(CompanyResource::getUrl('edit', ['record' => $this->record]));
                }),
            DeleteAction::make()->modalDescription('Staff keep their accounts and the programmes they started. Unused tokens are lost.'),
        ];
    }
}
