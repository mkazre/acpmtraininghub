<?php

namespace App\Filament\Candidacy\Resources\Candidates\Pages;

use App\Filament\Candidacy\Resources\Candidates\CandidateResource;
use App\Services\Candidacy\CandidacyService;
use Filament\Actions\ViewAction;
use Filament\Resources\Pages\EditRecord;

class EditCandidate extends EditRecord
{
    protected static string $resource = CandidateResource::class;

    protected function getHeaderActions(): array
    {
        return [ViewAction::make()];
    }

    protected function afterSave(): void
    {
        app(CandidacyService::class)->refresh($this->record);
    }

    protected function getRedirectUrl(): string
    {
        return CandidateResource::getUrl('view', ['record' => $this->record]);
    }
}
