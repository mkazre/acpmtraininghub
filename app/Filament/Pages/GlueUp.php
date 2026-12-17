<?php

namespace App\Filament\Pages;

use App\Models\Company;
use App\Models\GlueUpEvent;
use App\Models\GlueUpMember;
use App\Models\Setting;
use App\Services\GlueUp\GlueUpClient;
use App\Services\GlueUp\GlueUpException;
use App\Services\GlueUp\GlueUpSync;
use App\Support\AlertHooks;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Actions;
use Filament\Schemas\Components\EmbeddedSchema;
use Filament\Schemas\Components\Form;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Text;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Carbon;

/** Connection to ACPM's Glue Up account: keys, test, what to copy across, and the last result. */
class GlueUp extends Page
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedLink;

    protected static string|\UnitEnum|null $navigationGroup = 'System';

    protected static ?int $navigationSort = 1;

    protected static ?string $title = 'Glue Up';

    protected static ?string $slug = 'glue-up';

    public ?array $data = [];

    /** Setting keys edited here => default. The private key is kept apart: it is stored encrypted and never shown. */
    private const DEFAULTS = [
        'glueup_public_key' => null, 'glueup_organization_id' => '4486', 'glueup_time_mode' => 'clock',
        'glueup_sync_events' => false, 'glueup_sync_members' => false, 'glueup_sync_companies' => false, 'glueup_remove_lapsed' => false, 'glueup_sign_in' => false,
    ];

    public static function canAccess(): bool
    {
        return (bool) auth()->user()?->hasRole('admin');
    }

    public function mount(): void
    {
        $this->form->fill(collect(self::DEFAULTS)->map(fn ($default, $key) => Setting::get($key, $default))->all());
    }

    public function form(Schema $schema): Schema
    {
        return $schema->statePath('data')->components([
            Section::make('Connection')->columns(2)->schema([
                TextInput::make('glueup_public_key')->label('Public key')->autocomplete(false)->maxLength(500),
                TextInput::make('private_key')->label('Private key')->password()->autocomplete('new-password')->maxLength(2000)
                    ->placeholder(fn () => Setting::get('glueup_private_key') ? 'Saved. Leave empty to keep it.' : null)
                    ->helperText('Stored encrypted and never shown again.'),
                TextInput::make('glueup_organization_id')->label('Organisation ID')->numeric(),
                Select::make('glueup_time_mode')->label('Event times')->selectablePlaceholder(false)
                    ->options(['clock' => 'As documented by Glue Up', 'instant' => 'Alternative, if times are 6 hours out'])
                    ->helperText('Compare one event with Glue Up after the first update.'),
            ]),
            Section::make('What to use')->schema([
                Toggle::make('glueup_sync_events')->label('Show Glue Up events on the Events page')->helperText('Adds the page /events. "Register" opens the event in Glue Up.'),
                Toggle::make('glueup_sync_members')->label('Recognise ACPM members automatically')->helperText('Learners whose verified email address is in the Glue Up membership directory get member status and member prices. New learners can then no longer get member prices by only typing a member number.'),
                Toggle::make('glueup_sync_companies')->label('Copy corporate members and their staff')->helperText('Fills Corporate accounts with each company, its administrator as main contact, its membership status and its people. Leads are not available through this connection: import them under Marketing, Leads.'),
                Toggle::make('glueup_remove_lapsed')->label('Remove member prices when someone leaves the directory')->helperText('Only affects learners recognised through Glue Up. Switch on once the member count below looks right.'),
                Toggle::make('glueup_sign_in')->label('Show "Log in with Glue Up" on the login page'),
            ]),
            Section::make('Last update')->schema([Text::make(fn () => $this->summary())]),
        ]);
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([
            Form::make([EmbeddedSchema::make('form')])->id('form')->livewireSubmitHandler('save')
                ->footer([Actions::make([Action::make('save')->label('Save')->submit('save')->keyBindings(['mod+s'])])]),
        ]);
    }

    public function save(): void
    {
        $state = $this->form->getState();
        AlertHooks::settings('Glue Up settings', collect(self::DEFAULTS)->map(fn ($d, $k) => Setting::get($k, $d))->all() + ['private_key' => null], $state, url('/admin/glue-up'));
        if (filled($state['private_key'] ?? null)) {
            GlueUpClient::storePrivateKey(trim($state['private_key']));
        }
        foreach (array_keys(self::DEFAULTS) as $key) {
            Setting::put($key, is_string($state[$key] ?? null) ? trim($state[$key]) : ($state[$key] ?? null));
        }
        $this->data['private_key'] = null;
        Notification::make()->title('Saved')->success()->send();
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('test')->label('Test connection')->icon(Heroicon::OutlinedSignal)->color('gray')->action('test'),
            Action::make('sync')->label('Update now')->icon(Heroicon::OutlinedArrowPath)->action('sync'),
        ];
    }

    /** Asks for one record of each kind, which shows exactly what ACPM's keys may read. */
    public function test(GlueUpClient $client): void
    {
        $lines = [];
        $failed = 0;
        foreach (['Events' => '/event/list', 'Members' => '/membershipDirectory/members', 'Companies' => '/membershipDirectory/corporateMemberships', 'Invoices' => '/finance/invoice/list'] as $label => $path) {
            try {
                $total = $client->request('POST', $path, ['projection' => [], 'filter' => [], 'offset' => 0, 'limit' => 1])['total'];
                $lines[] = $label.': working'.($total === null ? '' : ' ('.number_format($total).' found)');
            } catch (GlueUpException $e) {
                $failed++;
                $lines[] = $label.': '.$e->getMessage();
            }
        }
        Notification::make()->title($failed === 0 ? 'Glue Up is connected' : ($failed === 4 ? 'Not connected' : 'Partly connected'))
            ->body(implode('<br>', array_map('e', $lines)))->persistent()->{$failed === 0 ? 'success' : ($failed === 4 ? 'danger' : 'warning')}()->send();
    }

    public function sync(GlueUpClient $client, GlueUpSync $sync): void
    {
        if (! $client->configured()) {
            Notification::make()->title('Add and save the Glue Up keys first')->warning()->send();

            return;
        }
        if (! setting('glueup_sync_events', false) && ! setting('glueup_sync_members', false) && ! setting('glueup_sync_companies', false)) {
            Notification::make()->title('Switch on events, members or companies and save first')->warning()->send();

            return;
        }
        set_time_limit(300);
        $errors = $sync->run()['errors'];
        Notification::make()->title($errors ? 'Finished with problems' : 'Updated from Glue Up')->body(e(implode(' ', $errors)) ?: null)->{$errors ? 'danger' : 'success'}()->send();
    }

    private function summary(): string
    {
        $last = Setting::get('glueup_last_sync');
        if (! $last) {
            return 'Nothing has been copied yet. Updates run every hour once this is switched on.';
        }

        return Carbon::parse($last['at'])->timezone(config('app.timezone'))->format('j F Y, H:i').'. '
            .GlueUpEvent::upcoming()->count().' upcoming events. '
            .GlueUpMember::where('is_active', true)->count().' active members, of whom '
            .GlueUpMember::where('is_active', true)->whereNotNull('user_id')->count().' have a Training Hub account. '
            .Company::where('membership_status', 'active')->count().' corporate members.'
            .($last['errors'] ? ' Problems: '.implode(' ', $last['errors']) : '');
    }
}
