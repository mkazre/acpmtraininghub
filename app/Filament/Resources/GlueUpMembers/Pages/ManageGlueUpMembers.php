<?php

namespace App\Filament\Resources\GlueUpMembers\Pages;

use App\Filament\Pages\GlueUpImport;
use App\Filament\Resources\GlueUpMembers\GlueUpMemberResource;
use App\Models\GlueUpMember;
use App\Models\Setting;
use App\Services\Memberships;
use App\Support\AlertHooks;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ManageRecords;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Support\Icons\Heroicon;

class ManageGlueUpMembers extends ManageRecords
{
    protected static string $resource = GlueUpMemberResource::class;

    public function getTabs(): array
    {
        $count = GlueUpMember::groupBy('status')->selectRaw('status, count(*) as n')->pluck('n', 'status');
        $tab = fn (string $status, string $label, string $color) => Tab::make($label)->badge($count[$status] ?? 0)->badgeColor($color)->modifyQueryUsing(fn ($query) => $query->where('status', $status));

        return [
            'active' => $tab('active', 'Active', 'success'),
            'due' => $tab('due', 'Due for renewal', 'warning'),
            'lapsed' => $tab('lapsed', 'Lapsed', 'gray'),
            'all' => Tab::make('Everyone')->badge($count->sum())->badgeColor('gray'),
        ];
    }

    protected function getHeaderActions(): array
    {
        return [
            $this->rulesAction(),
            Action::make('import')->label('Import from Glue Up')->icon(Heroicon::OutlinedArrowUpTray)->color('gray')->url(fn () => GlueUpImport::getUrl()),
            CreateAction::make()->label('Add member')->slideOver()->mutateDataUsing(fn (array $data) => $data + ['source' => 'Added by hand'])
                ->after(fn (GlueUpMember $record) => app(Memberships::class)->changed($record)),
        ];
    }

    private function rulesAction(): Action
    {
        return Action::make('rules')->label('Renewal rules')->icon(Heroicon::OutlinedAdjustmentsHorizontal)->color('gray')->modalSubmitActionLabel('Save')
            ->fillForm(fn () => ($r = Memberships::rules()) ? [
                'auto' => $r['grace'] !== null, 'grace' => $r['grace'] ?? 30, 'reminders' => $r['reminders'], 'reminder_days' => array_map('strval', $r['reminder_days']), 'id_on_cpd' => $r['id_on_cpd'],
            ] : [])
            ->schema([
                Toggle::make('auto')->label('End memberships automatically')->live()
                    ->helperText('Off: people whose date has passed stay "Due for renewal" and keep member prices until you mark them as lapsed.'),
                TextInput::make('grace')->label('Days of grace after the expiry date')->numeric()->integer()->minValue(0)->maxValue(730)->required()->suffix('days')->visible(fn (Get $get) => $get('auto'))
                    ->helperText('During these days the person is "Due for renewal" and keeps member prices. 0 means the benefits stop the day after the membership expires.'),
                Toggle::make('reminders')->label('Email members a reminder to renew')->live()
                    ->helperText('Goes to active members, with a link to the renewal page in Glue Up. Sent in small batches during the day; needs the cron job in cPanel.'),
                CheckboxList::make('reminder_days')->label('When?')->options(['60' => '60 days before', '30' => '30 days before', '14' => '14 days before', '7' => '7 days before', '1' => '1 day before'])
                    ->columns(3)->required()->visible(fn (Get $get) => $get('reminders')),
                Toggle::make('id_on_cpd')->label('Print the ID number on CPD records')->helperText('On the PDF that learners download for themselves. For certificates, add the field "ID number" in the Certificate designer.'),
            ])
            ->action(function (array $data, Memberships $svc) {
                $before = (array) Setting::get('membership_rules', []);
                $data += ['grace' => $before['grace'] ?? 30, 'reminder_days' => $before['reminder_days'] ?? [30, 7]]; // hidden fields keep their value
                Setting::put('membership_rules', $data);
                AlertHooks::settings('Membership renewal rules', $before, $data, url('/admin/acpm-members'));
                $svc->refresh();
                Notification::make()->title('Saved')->success()->send();
            });
    }
}
