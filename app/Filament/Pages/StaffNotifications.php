<?php

namespace App\Filament\Pages;

use App\Filament\Concerns\AdminOnly;
use App\Filament\Resources\StaffAlerts\StaffAlertResource;
use App\Models\Campaign;
use App\Services\StaffAlerts;
use App\Support\AlertEvents;
use App\Support\AlertHooks;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\TagsInput;
use Filament\Forms\Components\TimePicker;
use Filament\Forms\Components\Toggle;
use Filament\Forms\Components\ToggleButtons;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Actions;
use Filament\Schemas\Components\EmbeddedSchema;
use Filament\Schemas\Components\Form;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Tabs;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Schemas\Components\Text;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;

/** Who at ACPM is emailed about what, and when. The list of events is App\Support\AlertEvents. */
class StaffNotifications extends Page
{
    use AdminOnly;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedBellAlert;

    protected static string|\UnitEnum|null $navigationGroup = 'System';

    protected static ?int $navigationSort = 0;

    protected static ?string $title = 'Notifications';

    protected static ?string $slug = 'notifications';

    public ?array $data = [];

    public function mount(StaffAlerts $alerts): void
    {
        $s = $alerts->settings();
        $s['emails'] = $s['emails'] ?: $alerts->mainList();
        $events = [];
        foreach (AlertEvents::GROUPS as $group => [, $list]) {
            $s['groups'][$group] ??= [];
            foreach (array_keys($list) as $event) {
                $events[$event] = ['mode' => $alerts->mode($event), 'emails' => $s['events'][$event]['emails'] ?? []];
            }
        }
        $this->form->fill(['events' => $events] + $s);
    }

    public function form(Schema $schema): Schema
    {
        return $schema->statePath('data')->components([
            Section::make('Who gets the emails')->columns(2)->schema([
                self::emails('emails')->label('Main list')->required()->columnSpanFull()
                    ->helperText('Add as many addresses as you like. They get every message below, except where you choose other addresses.'),
                Toggle::make('all_admins')->label('Also send to everyone with the Admin role')->inline(false),
                Toggle::make('facilitators')->label('Also tell all facilitators about assignments and quizzes to mark')->inline(false),
                TimePicker::make('digest_time')->label('Time of the daily summary')->seconds(false)->required()
                    ->helperText('One email with everything set to "Daily summary". Nothing is sent on days without news.'),
                Text::make(fn () => Campaign::canSend()
                    ? 'The scheduled tasks are running, so the summary goes out on time.'
                    : 'The cron job in cPanel is not running. The summary then goes out with the first visit to the website after this time.'),
            ]),
            Tabs::make('Events')->persistTabInQueryString('group')->tabs(array_map(
                fn (string $group) => Tab::make(AlertEvents::GROUPS[$group][0])->schema([
                    self::emails('groups.'.$group)->label('Send everything on this tab to')->placeholder('Main list')
                        ->helperText('Leave empty to use the main list.'),
                    ...array_map(
                        fn (string $event, array $about) => Grid::make(['default' => 1, 'lg' => 2])->schema([
                            ToggleButtons::make('events.'.$event.'.mode')->label($about[0])->helperText($about[2])->required()->markAsRequired(false)->inline()->grouped()
                                ->options(AlertEvents::MODES)->colors(['off' => 'gray', 'now' => 'primary', 'daily' => 'warning']),
                            self::emails('events.'.$event.'.emails')->label('Only to')->placeholder('Same as above'),
                        ]),
                        array_keys(AlertEvents::GROUPS[$group][1]), AlertEvents::GROUPS[$group][1],
                    ),
                ]),
                array_keys(AlertEvents::GROUPS),
            )),
        ]);
    }

    private static function emails(string $name): TagsInput
    {
        return TagsInput::make($name)->placeholder('Add email address')->splitKeys([',', ';', ' ', 'Tab'])->nestedRecursiveRules(['email', 'max:190'])
            ->validationMessages(['*.email' => 'One of these is not a valid email address.'])->trim();
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([
            Form::make([EmbeddedSchema::make('form')])->id('form')->livewireSubmitHandler('save')
                ->footer([Actions::make([Action::make('save')->label('Save notifications')->submit('save')->keyBindings(['mod+s'])])]),
        ]);
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('history')->label('Notification history')->icon(Heroicon::OutlinedClock)->color('gray')->url(fn () => StaffAlertResource::getUrl()),
            Action::make('test')->label('Send a test')->icon(Heroicon::OutlinedPaperAirplane)->color('gray')->requiresConfirmation()
                ->modalDescription(fn () => 'Sends a test message to the saved main list: '.implode(', ', app(StaffAlerts::class)->mainList()).'.')
                ->action(fn () => $this->test(app(StaffAlerts::class))),
        ];
    }

    public function save(StaffAlerts $alerts): void
    {
        $state = $this->form->getState();
        $state['digest_time'] = substr((string) $state['digest_time'], 0, 5);
        $before = $alerts->settings();
        $names = ['emails' => 'main list', 'all_admins' => 'send to all admins', 'facilitators' => 'tell facilitators', 'digest_time' => 'time of the daily summary', 'groups' => 'addresses per group', 'events' => 'choices per event'];
        // Compare what is in force, so the first save does not report every default as a change
        foreach (array_keys($state['events']) as $event) {
            $before['events'][$event] = ['mode' => $alerts->mode($event), 'emails' => $before['events'][$event]['emails'] ?? []];
            $state['events'][$event] = ['mode' => $state['events'][$event]['mode'], 'emails' => array_values($state['events'][$event]['emails'] ?? [])];
        }
        foreach (array_keys($state['groups']) as $group) {
            $before['groups'][$group] ??= [];
            $state['groups'][$group] = array_values($state['groups'][$group] ?? []);
        }
        $before['emails'] = $before['emails'] ?: $alerts->mainList();
        ksort($before['events']);
        $after = $state;
        ksort($after['events']);
        ksort($before['groups']);
        ksort($after['groups']);
        $named = fn (array $s) => collect($names)->mapWithKeys(fn ($name, $key) => [$name => $s[$key] ?? null])->all();
        AlertHooks::settings('Notifications', $named($before), $named($after), self::getUrl());

        $alerts->save($state);
        Notification::make()->title('Notifications saved')->success()->send();
    }

    private function test(StaffAlerts $alerts): void
    {
        $results = $alerts->test();
        $failed = array_filter($results);
        Notification::make()->title($failed ? 'Some test emails could not be sent' : 'Test sent to '.count($results).' '.str('address')->plural(count($results)))
            ->body(e(implode(', ', array_keys($failed ?: $results))))->persistent()->{$failed ? 'danger' : 'success'}()->send();
    }
}
