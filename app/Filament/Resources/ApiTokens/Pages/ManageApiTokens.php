<?php

namespace App\Filament\Resources\ApiTokens\Pages;

use App\Filament\Resources\ApiTokens\ApiTokenResource;
use App\Models\ApiToken;
use Filament\Actions\Action;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ManageRecords;
use Filament\Support\Icons\Heroicon;

class ManageApiTokens extends ManageRecords
{
    protected static string $resource = ApiTokenResource::class;

    public function getSubheading(): ?string
    {
        return 'REST API base: '.url('/api/v1').'  ·  Send the token as “Authorization: Bearer …”';
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('issue')->label('New token')->icon(Heroicon::OutlinedPlus)
                ->schema([
                    TextInput::make('name')->required()->placeholder('e.g. CRM integration'),
                    CheckboxList::make('abilities')->options(['read' => 'Read (courses, users, enrolments, certificates)', 'write' => 'Write (create users, enrol)'])->default(['read'])->required(),
                    DateTimePicker::make('expires_at')->native(false),
                ])
                ->action(function (array $data) {
                    [$token, $plain] = ApiToken::issue(auth()->user(), $data['name'], $data['abilities']);
                    $token->update(['expires_at' => $data['expires_at'] ?? null]);
                    Notification::make()->title('Copy your token now. It will not be shown again.')->body($plain)->persistent()->success()->send();
                }),
        ];
    }
}
