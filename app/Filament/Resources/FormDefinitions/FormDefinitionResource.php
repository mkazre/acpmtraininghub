<?php

namespace App\Filament\Resources\FormDefinitions;

use App\Filament\Resources\FormDefinitions\Pages\CreateFormDefinition;
use App\Filament\Resources\FormDefinitions\Pages\EditFormDefinition;
use App\Filament\Resources\FormDefinitions\Pages\ListFormDefinitions;
use App\Filament\Resources\FormDefinitions\RelationManagers\SubmissionsRelationManager;
use App\Filament\Support\Fields;
use App\Models\Course;
use App\Models\FormDefinition;
use App\Models\FormSubmission;
use App\Support\FormEngine;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TagsInput;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\ToggleColumn;
use Filament\Tables\Table;
use Illuminate\Support\Str;

class FormDefinitionResource extends Resource
{
    protected static ?string $model = FormDefinition::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedInboxStack;

    protected static string|\UnitEnum|null $navigationGroup = 'Website';

    protected static ?string $navigationLabel = 'Forms';

    protected static ?int $navigationSort = 5;

    public static function getNavigationBadge(): ?string
    {
        return FormSubmission::whereNull('read_at')->count() ?: null;
    }

    /** Field types an editor can add. Inside a repeating group, steps and groups are left out. */
    private static function types(bool $nested): array
    {
        return array_filter([
            'step' => $nested ? null : 'Step (starts a new page)',
            'heading' => 'Section heading', 'paragraph' => 'Information text',
            'text' => 'Text', 'email' => 'Email', 'tel' => 'Phone', 'number' => 'Number', 'date' => 'Date', 'daterange' => 'Date range (from – to)', 'url' => 'Website', 'textarea' => 'Paragraph answer',
            'select' => 'Dropdown', 'radio' => 'Choose one (buttons)', 'checkboxes' => 'Choose several (tick boxes)', 'checkbox' => 'Single tick box / consent',
            'company' => 'Company (from corporate accounts)',
            'file' => 'File upload',
            'sessions' => $nested ? null : 'Programme sessions (people choose dates and topics)',
            'duration' => 'Worked-out duration (years and months between two dates)',
            'group' => $nested ? null : 'Repeating group (e.g. add another council)',
            'password' => $nested ? null : 'Create password (only for visitors without an account)',
        ]);
    }

    /** The settings of one field. Used for the form and, one level down, for the fields of a repeating group. */
    private static function fieldSchema(bool $nested = false): array
    {
        $is = fn (array $types) => fn (Get $get) => in_array($get('type'), $types, true);
        $input = ['text', 'email', 'tel', 'number', 'date', 'daterange', 'url', 'textarea', 'select', 'radio', 'checkboxes', 'checkbox', 'company', 'file', 'group', 'password', 'duration', 'sessions'];
        $choices = ['select', 'radio', 'checkboxes'];

        return [
            Select::make('type')->options(self::types($nested))->default('text')->required()->live()->native(false),
            TextInput::make('label')->label(fn (Get $get) => $get('type') === 'step' ? 'Step title' : 'Question / label')
                ->required(fn (Get $get) => $get('type') !== 'paragraph')->live(onBlur: true)
                ->afterStateUpdated(fn (Set $set, Get $get, ?string $state) => blank($get('name')) && in_array($get('type'), $input, true) ? $set('name', Str::limit(Str::snake(preg_replace('/[^A-Za-z0-9 ]/', '', (string) $state)), 40, '')) : null),
            TextInput::make('name')->label('Field key')->rule('alpha_dash')->required($is($input))->visible($is($input))
                ->helperText('Short name for this answer, used in "show only if" rules and exports.'),
            Select::make('width')->options(['full' => 'Full width', 'half' => 'Half width'])->default('full')->visible($is(['text', 'email', 'tel', 'number', 'date', 'url', 'select', 'company'])),
            Toggle::make('required')->inline(false)->visible($is(array_diff($input, ['duration']))),
            TextInput::make('placeholder')->visible($is(['text', 'email', 'tel', 'number', 'url', 'textarea', 'select', 'company'])),
            TextInput::make('default')->label('Starts as')->helperText('Optional answer filled in already, e.g. South Africa.')->visible($is(['text', 'select', 'radio', 'number'])),
            Textarea::make('description')->label('Step introduction')->rows(2)->columnSpanFull()->visible($is(['step'])),
            Textarea::make('help')->label(fn (Get $get) => $get('type') === 'paragraph' ? 'Text' : 'Help text')->rows(fn (Get $get) => $get('type') === 'paragraph' ? 5 : 2)->columnSpanFull()
                ->visible(fn (Get $get) => $get('type') !== 'step'),
            Textarea::make('options')->label('Choices')->helperText('One choice per line.')->rows(4)->columnSpanFull()->visible($is($choices)),
            Section::make('Choices that depend on another answer')->compact()->collapsed()->columnSpanFull()->visible($is($choices))->schema([
                TextInput::make('options_from')->label('Depends on the answer to (field key)')->helperText('E.g. the council chosen. When that answer matches a list below, its choices are used instead.'),
                Repeater::make('option_sets')->hiddenLabel()->schema([
                    TextInput::make('when')->label('When the answer is')->required(),
                    Textarea::make('options')->label('Choices (one per line)')->rows(3)->required(),
                ])->columns(2)->defaultItems(0)->addActionLabel('Add a list of choices')->collapsible()
                    ->itemLabel(fn (array $state) => $state['when'] ?? null),
            ]),
            TextInput::make('other_label')->label('Last choice')->default('My company is not listed')->visible($is(['company']))
                ->helperText('Shown after the companies that have a corporate account.'),
            Section::make('File upload settings')->compact()->columnSpanFull()->visible($is(['file']))->columns(4)->schema([
                TextInput::make('accept')->label('Allowed file types')->placeholder(FormEngine::DEFAULT_FILE_TYPES)->columnSpan(2)
                    ->helperText('Separate with commas. Allowed: '.implode(', ', FormEngine::SAFE_FILE_TYPES).'.'),
                TextInput::make('max_mb')->label('Largest file (MB)')->numeric()->minValue(1)->maxValue(50)->default(10),
                TextInput::make('max_files')->label('Most files')->numeric()->minValue(1)->maxValue(20)->default(1),
                TextInput::make('button_label')->label('Button text')->placeholder('Choose a file')->columnSpan(2),
            ]),
            Section::make('Programme session settings')->compact()->columnSpanFull()->visible($is(['sessions']))->columns(4)->schema([
                Select::make('course')->label('Sessions of the programme')->columnSpan(2)->required($is(['sessions']))->native(false)->searchable()
                    ->options(fn () => Course::whereHas('liveSessions')->orderBy('title')->pluck('title', 'slug'))
                    ->helperText('People see this programme\'s upcoming sessions, with both topics, the practice area and what is still open.'),
                TextInput::make('max')->label('Most choices')->numeric()->minValue(0)->default(3)->helperText('0 for no limit.'),
                Toggle::make('include_reserve')->label('Also offer the reserve topics')->inline(false)
                    ->helperText('Topics without a date yet, set on the programme\'s Sessions tab.'),
                Toggle::make('show_taken')->label('Show taken sessions too (greyed out)')->inline(false)->default(true),
            ]),
            Section::make('Date range settings')->compact()->columnSpanFull()->visible($is(['daterange']))->columns(3)->schema([
                TextInput::make('from_label')->label('First date label')->placeholder('From'),
                TextInput::make('to_label')->label('Second date label')->placeholder('To'),
                Toggle::make('to_optional')->label('Second date is optional')->inline(false),
                Toggle::make('allow_present')->label('Offer "still ongoing"')->inline(false)->live(),
                TextInput::make('present_label')->label('"Still ongoing" wording')->placeholder('Still ongoing (to the present)')->visible(fn (Get $get) => (bool) $get('allow_present'))->columnSpan(2),
            ]),
            Section::make('How the duration is worked out')->compact()->columnSpanFull()->visible($is(['duration']))->columns(2)->schema([
                TextInput::make('from_field')->label('Start date (field key)')->required($is(['duration']))
                    ->helperText('A date field, or a date range field (its first date). For the second date of a range, add .to, e.g. employment.to'),
                TextInput::make('to_field')->label('End date (field key)')->helperText('Leave empty to count up to today.'),
            ]),
            Toggle::make('approx')->label('Offer "this date is approximate"')->inline(false)->visible($is(['date', 'daterange'])),
            TextInput::make('max_length')->label('Longest answer (characters)')->numeric()->minValue(100)->maxValue(20000)->placeholder('10000')->visible($is(['textarea'])),
            Select::make('save_to')->label('Also save the answer on the account as')->options(FormEngine::SAVE_TO)->placeholder('Not saved on the account')
                ->helperText('Fills in the learner\'s profile, the sign-up details and certificates. "Email address" creates the account for visitors.')->visible($is(['text', 'email', 'tel', 'select', 'radio', 'checkbox', 'company'])),
            ...($nested ? [] : [
                Select::make('audience')->label('Who fills this in')->options(['public' => 'The person sending the form', 'staff' => 'ACPM staff only, when reviewing the answers'])
                    ->default('public')->native(false)->visible(fn (Get $get) => $get('type') !== 'password')
                    ->helperText('Staff-only fields never show on the website. Staff fill them in on the submission in the admin panel.'),
                Select::make('case_field')->label('Also save to the candidate case as')->options(FormEngine::CASE_FIELDS)->placeholder('Not saved on the case')
                    ->visible($is(['text', 'select', 'radio', 'company']))
                    ->helperText('Only for forms on the Structured Candidacy forms register.'),
                TextInput::make('follow_up')->label('When answered, open a follow-up action for ACPM')->placeholder('e.g. Follow up the CV the candidate will send later')
                    ->visible($is(array_diff($input, ['group', 'password', 'duration'])))
                    ->helperText('Only for forms on the Structured Candidacy forms register. The action appears in the coordinator queue.'),
                Repeater::make('fields')->label('Fields in each row')->schema(self::fieldSchema(true))->columns(3)->columnSpanFull()->visible($is(['group']))
                    ->collapsible()->cloneable()->reorderable()->addActionLabel('Add field to the group')
                    ->itemLabel(fn (array $state) => ($state['label'] ?? 'Field').(isset($state['type']) ? ' · '.$state['type'] : '')),
                TextInput::make('row_label')->label('Name of one row')->placeholder('e.g. Council')->visible($is(['group'])),
                TextInput::make('add_label')->label('Add button')->placeholder('e.g. Add another council')->visible($is(['group'])),
                TextInput::make('min_rows')->label('Rows to start with')->numeric()->minValue(0)->default(1)->visible($is(['group'])),
                TextInput::make('max_rows')->label('Most rows allowed')->numeric()->minValue(1)->default(5)->visible($is(['group'])),
            ]),
            Section::make('Show only if')->compact()->collapsed(fn (Get $get) => empty($get('show_if')))->columnSpanFull()->visible(fn (Get $get) => $get('type') !== 'step')->schema([
                Repeater::make('show_if')->hiddenLabel()->schema(self::conditionSchema())->columns(3)->defaultItems(0)
                    ->addActionLabel('Add a condition')->helperText('All conditions must match. Inside a group, the row\'s own answers are checked first.'),
            ]),
        ];
    }

    private static function conditionSchema(): array
    {
        return [
            TextInput::make('field')->label('Field key')->required(),
            Select::make('operator')->options(FormEngine::OPERATORS)->default('is')->required()->live()->native(false),
            Textarea::make('value')->rows(1)->autosize()->visible(fn (Get $get) => ! in_array($get('operator'), ['filled', 'empty'], true)),
        ];
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(3)->components([
            Section::make('Fields')->columnSpan(2)->description('Drag to reorder. Add a "Step" to split the form into pages. Embed with the “Form” block in the page builder, or link to its own page.')->schema([
                // One line per field; its settings open in a pop-up. Long forms stay quick to edit.
                Repeater::make('fields')->hiddenLabel()->schema([Hidden::make('type'), Hidden::make('label'), Hidden::make('name')])
                    ->reorderable()->cloneable()->collapsible(false)
                    ->itemLabel(fn (array $state) => (($state['type'] ?? '') === 'step' ? '▶ STEP: ' : '').($state['label'] ?? 'Field')
                        .(isset($state['type']) && $state['type'] !== 'step' ? ' · '.(self::types(false)[$state['type']] ?? $state['type']) : '')
                        .(! empty($state['required']) ? ' · required' : '').(! empty($state['show_if']) ? ' · conditional' : ''))
                    ->extraItemActions([
                        Action::make('edit')->label('Edit')->icon(Heroicon::OutlinedPencilSquare)->modalHeading('Edit field')->modalWidth('4xl')
                            ->schema(fn () => [Grid::make(3)->schema(self::fieldSchema())])
                            ->fillForm(fn (array $arguments, Repeater $component) => $component->getRawState()[$arguments['item']] ?? [])
                            ->action(function (array $data, array $arguments, Repeater $component): void {
                                $state = $component->getRawState();
                                $state[$arguments['item']] = $data;
                                $component->state($state);
                            }),
                    ])
                    ->addAction(fn (Action $action) => $action->label('Add field')->modalHeading('Add field')->modalWidth('4xl')
                        ->schema(fn () => [Grid::make(3)->schema(self::fieldSchema())])
                        ->action(function (array $data, Repeater $component): void {
                            $state = $component->getRawState();
                            $state[(string) Str::uuid()] = $data;
                            $component->state($state);
                        })),
            ]),
            Section::make('Settings')->columnSpan(1)->schema([
                Fields::title('name', 'Form name'),
                TextInput::make('slug')->required()->rule('alpha_dash')
                    ->helperText(fn (?FormDefinition $record) => $record ? 'Its own page: '.route('forms.show', $record->slug) : null),
                Textarea::make('settings.intro')->label('Introduction')->rows(3)->helperText('Shown at the top of the form\'s own page.'),
                TagsInput::make('notify_emails')->label('Also email submissions to')->placeholder('Add email')->splitKeys([',', ';', ' '])->nestedRecursiveRules(['email'])
                    ->helperText('Extra addresses for this form only. The addresses under System, Notifications are always included.'),
                TextInput::make('submit_label')->default('Submit'),
                Textarea::make('success_message')->default('Thank you. We will be in touch shortly.')->rows(2),
                Toggle::make('settings.drafts')->label('Save and finish later')
                    ->helperText('Signed-in learners can save their answers and come back. Answers are also saved at every step.'),
                Toggle::make('settings.remember')->label('Learners fill it in once')
                    ->helperText('Answers are kept with the learner, filled in next time, and can be updated from their profile. Each update is kept with its date and time.'),
                Select::make('settings.account')->label('Accounts')->options(['optional' => 'Anyone can send it', 'required' => 'Only signed-in learners, or visitors who create an account in the form'])->default('optional')->native(false)
                    ->helperText('To let visitors create an account, add an Email field saved as "Email address" and a "Create password" field.'),
                Select::make('settings.eligibility.who')->label('Who may send it')->native(false)->default('anyone')->live()
                    ->options(['anyone' => 'Anyone', 'signed_in' => 'Signed-in people only', 'members' => 'Active ACPM members only (checked by the system)'])
                    ->helperText('Membership is checked against the person\'s membership record from Glue Up.'),
                TagsInput::make('settings.eligibility.grades')->label('Only these membership grades')->placeholder('Add a grade')
                    ->suggestions(fn () => (array) setting('membership_grades', []))->visible(fn (Get $get) => $get('settings.eligibility.who') === 'members')
                    ->helperText('Type each grade exactly as it shows on the membership record, e.g. the full member grades. Leave empty for any active member.'),
                Toggle::make('settings.eligibility.committee')->label('Committee members may also send it')->default(true)->visible(fn (Get $get) => $get('settings.eligibility.who') === 'members')
                    ->helperText('Tick "Committee member" on a person under Users.'),
                Textarea::make('settings.eligibility.message')->label('Message for people who may not send it')->rows(3)->visible(fn (Get $get) => $get('settings.eligibility.who') !== 'anyone')
                    ->placeholder('This form is only for ACPM members.'),
                TextInput::make('settings.redirect_url')->label('Afterwards, go to')->placeholder('/my-learning')->helperText('Optional. When the form was opened for a programme, the learner goes on to pay for it instead.'),
                Fields::active(),
            ]),
            Section::make('What happens after sending')->columnSpanFull()->collapsible()
                ->description('Rules that look at the answers. The first matching "go to" or "stop" wins; every matching "ask the company" runs.')->schema([
                    Repeater::make('settings.rules')->hiddenLabel()->schema([
                        ...self::conditionSchema(),
                        Select::make('action')->label('Then')->options([
                            'join_company' => 'Ask the chosen company to confirm this person',
                            'redirect' => 'Go to a page instead of paying',
                            'stop' => 'Do not go on to payment; show a message',
                        ])->required()->live()->native(false),
                        TextInput::make('company_field')->label('Company field key')->visible(fn (Get $get) => $get('action') === 'join_company')->required(fn (Get $get) => $get('action') === 'join_company'),
                        TextInput::make('url')->label('Page address')->placeholder('/my-learning/company')->visible(fn (Get $get) => $get('action') === 'redirect')->required(fn (Get $get) => $get('action') === 'redirect'),
                        Textarea::make('message')->rows(2)->visible(fn (Get $get) => $get('action') === 'stop')->required(fn (Get $get) => $get('action') === 'stop'),
                    ])->columns(3)->defaultItems(0)->collapsible()->addActionLabel('Add a rule'),
                ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table->columns([
            TextColumn::make('name')->weight('semibold')->description(fn ($record) => 'slug: '.$record->slug),
            TextColumn::make('submissions_count')->counts('submissions')->label('Submissions'),
            ToggleColumn::make('is_active')->label('Active'),
        ])->recordActions([EditAction::make()]);
    }

    public static function getRelations(): array
    {
        return [SubmissionsRelationManager::class];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListFormDefinitions::route('/'),
            'create' => CreateFormDefinition::route('/create'),
            'edit' => EditFormDefinition::route('/{record}/edit'),
        ];
    }
}
