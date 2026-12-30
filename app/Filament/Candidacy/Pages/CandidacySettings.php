<?php

namespace App\Filament\Candidacy\Pages;

use App\Models\Setting;
use App\Services\Candidacy\Access;
use App\Services\Candidacy\Messages;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Actions;
use Filament\Schemas\Components\EmbeddedSchema;
use Filament\Schemas\Components\Form;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Tabs;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;

/** General settings of the Structured Candidacy Programme, and the wording of every email it sends. */
class CandidacySettings extends Page
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCog6Tooth;

    protected static string|\UnitEnum|null $navigationGroup = 'Structured Candidacy set-up';

    protected static ?string $navigationLabel = 'Settings and emails';

    protected static ?string $title = 'Structured Candidacy settings';

    protected static ?string $slug = 'candidacy-settings';

    protected static ?int $navigationSort = 20;

    public ?array $data = [];

    public static function canAccess(): bool
    {
        return Access::canManage(auth()->user());
    }

    public function mount(): void
    {
        $messages = [];
        foreach (array_keys(Messages::DEFAULTS) as $key) {
            $messages[$key] = Messages::get($key);
        }
        $this->form->fill(['settings' => (array) Setting::get('candidacy', []) + ['programme_name' => 'Structured Candidacy Programme', 'reference_prefix' => 'SCP', 'verify_days' => 5,
            'remind_days_before' => 3, 'remind_every_days' => 3, 'menu_for_everyone' => false], 'messages' => $messages]);
    }

    public function form(Schema $schema): Schema
    {
        return $schema->statePath('data')->components([
            Tabs::make()->persistTabInQueryString()->tabs([
                Tab::make('General')->icon(Heroicon::OutlinedAdjustmentsHorizontal)->schema([
                    Section::make()->columns(2)->schema([
                        TextInput::make('settings.programme_name')->label('Programme name')->required()->maxLength(120),
                        TextInput::make('settings.reference_prefix')->label('Case reference prefix')->required()->maxLength(8)->alphaNum()->helperText('E.g. SCP gives SCP-2027-0001.'),
                        TextInput::make('settings.rules_version')->label('Default Council rules version')->maxLength(190)->helperText('Used when a cohort does not name one.'),
                        TextInput::make('settings.verify_days')->label('Days to verify an intake form')->numeric()->minValue(1)->maxValue(90)->required(),
                        Toggle::make('settings.menu_for_everyone')->label('Show "My candidacy" in every learner\'s menu')->helperText('Off: only people with a case see it. They can still reach it from the programme page.'),
                    ]),
                    Section::make('Reminders')->columns(2)->description('Sent every morning when the scheduled tasks run (the cron job in cPanel).')->schema([
                        TextInput::make('settings.remind_days_before')->label('Remind this many days before the due date')->numeric()->minValue(0)->maxValue(60)->required(),
                        TextInput::make('settings.remind_every_days')->label('Then repeat every … days while open')->numeric()->minValue(1)->maxValue(60)->required(),
                        Toggle::make('settings.emails_off')->label('Pause all Structured Candidacy emails')->helperText('For testing. Nothing is sent to candidates, mentors or supervisors while this is on.'),
                    ]),
                ]),
                Tab::make('Emails')->icon(Heroicon::OutlinedEnvelope)->schema([
                    Section::make()->description('Words in curly brackets are filled in when the email is sent: {name}, {reference}, {candidate}, {item}, {reason}, {due}, {decision}, {message}, {role}. A first line starting with "Dear" becomes the greeting. Leave blank lines between paragraphs.')
                        ->schema(collect(Messages::LABELS)->map(fn ($label, $key) => Section::make($label)->compact()->collapsible()->collapsed()->schema([
                            TextInput::make('messages.'.$key.'.subject')->label('Subject')->required()->maxLength(190),
                            Textarea::make('messages.'.$key.'.body')->label('Message')->rows(7)->required(),
                        ]))->values()->all()),
                ]),
            ]),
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
        $settings = $state['settings'];
        $settings['reference_prefix'] = strtoupper((string) $settings['reference_prefix']);
        Setting::put('candidacy', $settings);
        // only wording that differs from the standard text is kept, so later improvements to the standard text still arrive
        $messages = [];
        foreach ($state['messages'] as $key => $m) {
            if (($m['subject'] ?? '') !== (Messages::DEFAULTS[$key]['subject'] ?? '') || ($m['body'] ?? '') !== (Messages::DEFAULTS[$key]['body'] ?? '')) {
                $messages[$key] = $m;
            }
        }
        Setting::put('candidacy_messages', $messages);
        Notification::make()->title('Saved')->success()->send();
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('reset')->label('Restore the standard email wording')->color('gray')->requiresConfirmation()
                ->action(function () {
                    Setting::put('candidacy_messages', []);
                    $this->mount();
                    Notification::make()->title('Standard wording restored')->success()->send();
                }),
        ];
    }
}
