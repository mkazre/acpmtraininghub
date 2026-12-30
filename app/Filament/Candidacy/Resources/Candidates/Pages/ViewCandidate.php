<?php

namespace App\Filament\Candidacy\Resources\Candidates\Pages;

use App\Filament\Candidacy\Resources\Candidates\CandidateResource;
use App\Filament\Support\FormBuilderSchema;
use App\Models\Candidacy\Decision;
use App\Models\Candidacy\Route;
use App\Models\Candidacy\Stage;
use App\Models\Candidate;
use App\Models\CandidateCouncilRecord;
use App\Models\User;
use App\Services\Candidacy\Access;
use App\Services\Candidacy\CandidacyService;
use App\Services\Candidacy\Progress;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Placeholder;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Infolists\Components\TextEntry;
use Filament\Infolists\Components\ViewEntry;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ViewRecord;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Tabs;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\HtmlString;
use Illuminate\Support\Str;

/** One case: where it stands, the intake, and every action ACPM takes on it. */
class ViewCandidate extends ViewRecord
{
    protected static string $resource = CandidateResource::class;

    public function getTitle(): string
    {
        return $this->record->name.' · '.$this->record->reference;
    }

    private function service(): CandidacyService
    {
        return app(CandidacyService::class);
    }

    private function done(string $title): void
    {
        $this->record->refresh();
        Notification::make()->title($title)->success()->send();
    }

    public function infolist(Schema $schema): Schema
    {
        return $schema->components([
            Tabs::make()->columnSpanFull()->persistTabInQueryString()->tabs([
                Tab::make('Where it stands')->icon(Heroicon::OutlinedChartBar)->schema([
                    ViewEntry::make('summary')->hiddenLabel()->view('filament.candidacy.summary'),
                    Grid::make(4)->schema([
                        TextEntry::make('user.email')->label('Email')->copyable(),
                        TextEntry::make('user.phone')->label('Phone')->placeholder('—'),
                        TextEntry::make('cohort.name')->label('Cohort')->placeholder('—'),
                        TextEntry::make('employer')->placeholder('—')->helperText(fn (Candidate $c) => trim($c->job_title.' '.($c->province ? '· '.$c->province : ''))),
                        TextEntry::make('mentor.name')->label('Mentor')->placeholder('Not assigned')->helperText(fn (Candidate $c) => $c->mentor?->email),
                        TextEntry::make('supervisor.name')->label('Workplace supervisor')->placeholder('Not assigned')->helperText(fn (Candidate $c) => $c->supervisor?->email),
                        TextEntry::make('coordinator.name')->label('Coordinator')->placeholder('Not assigned'),
                        TextEntry::make('next_review_on')->label('Next review')->date('j M Y')->placeholder('—'),
                        TextEntry::make('intake_submitted_at')->label('Intake received')->dateTime('j M Y')->placeholder('—'),
                        TextEntry::make('intake_verified_at')->label('Intake verified')->dateTime('j M Y')->placeholder('Not yet'),
                        TextEntry::make('decision.label')->label('Intake decision')->placeholder('—')->helperText(fn (Candidate $c) => $c->decision_at?->format('j M Y')),
                        TextEntry::make('idp_agreed_at')->label('First plan agreed')->dateTime('j M Y')->placeholder('Not yet'),
                        TextEntry::make('ready_at')->label('Ready (ACPM)')->dateTime('j M Y')->placeholder('Not yet'),
                        TextEntry::make('submitted_at')->label('Submitted to the Council')->dateTime('j M Y')->placeholder('Not yet'),
                        TextEntry::make('outcome')->label('Council outcome')->placeholder('—')->helperText(fn (Candidate $c) => $c->outcome_at?->format('j M Y')),
                        TextEntry::make('council_category')->label('Council category / number')->state(fn (Candidate $c) => trim($c->council_category.' '.$c->registration_number) ?: null)->placeholder('—'),
                    ]),
                    Section::make('Registration periods')->compact()->collapsible()->schema([
                        TextEntry::make('registration_periods')->hiddenLabel()->placeholder('Not recorded yet. Record them when verifying the intake.')
                            ->state(fn (Candidate $c) => $c->registration_periods ? new HtmlString(collect($c->registration_periods)->map(fn ($p) => e(($p['from'] ?? '').' – '.($p['to'] ?? 'present').' · '.($p['treatment'] ?? '').(! empty($p['recognition']) ? ' · Council recognition: '.$p['recognition'] : '')))->implode('<br>')) : null),
                    ]),
                    Section::make('Internal notes')->compact()->collapsible()->visible(fn (Candidate $c) => filled($c->notes))->schema([TextEntry::make('notes')->hiddenLabel()->prose()]),
                ]),
                Tab::make('Intake form')->icon(Heroicon::OutlinedDocumentText)->schema([ViewEntry::make('intake_view')->hiddenLabel()->view('filament.candidacy.intake')]),
                Tab::make('Competency matrix')->icon(Heroicon::OutlinedTableCells)->schema([ViewEntry::make('coverage')->hiddenLabel()->view('filament.candidacy.coverage')]),
            ]),
        ]);
    }

    protected function getHeaderActions(): array
    {
        $manage = Access::canManage(auth()->user());
        $c = $this->record;

        return [
            Action::make('verify')->label($c->intake_verified_at ? 'Update intake review' : 'Verify intake')->icon(Heroicon::OutlinedShieldCheck)->color($c->intake_verified_at ? 'gray' : 'primary')
                ->visible($manage && $c->intake)->modalWidth('5xl')->slideOver()
                ->modalDescription('Confirm the stream and Council status, choose the route, and record the review. The candidate\'s own answers are on the Intake form tab.')
                ->fillForm(fn () => [
                    'stream' => $c->stream ?: (in_array($c->stream_claimed, ['CM', 'CPM'], true) ? $c->stream_claimed : null),
                    'council_status' => $c->council_status ?: $c->council_status_claimed, 'route_id' => $c->route_id, 'cohort_id' => $c->cohort_id,
                    'rules_version' => $c->rules_version, 'council_category' => $c->council_category, 'registration_number' => $c->registration_number,
                    'registration_periods' => $c->registration_periods ?? [], 'staff' => (array) $c->intake?->staff_data,
                ])
                ->schema(fn () => [
                    Section::make('Verified route')->columns(3)->schema([
                        Select::make('stream')->label('Verified stream')->options(Candidate::STREAMS)->required()->native(false)->helperText('Stated on the form: '.($c->stream_claimed ?: '—')),
                        Select::make('council_status')->label('Verified Council status')->options(Route::live()->ordered()->pluck('council_status', 'council_status'))->required()->live()->native(false)
                            ->afterStateUpdated(fn ($state, $set) => $set('route_id', Route::for($state)?->id))->helperText('Stated on the form: '.($c->council_status_claimed ?: '—')),
                        Select::make('route_id')->label('Route')->options(Route::live()->ordered()->pluck('title', 'id'))->required()->native(false),
                        Select::make('cohort_id')->label('Cohort')->relationship('cohort', 'name')->native(false),
                        TextInput::make('rules_version')->label('Applicable Council rules version')->maxLength(190),
                        TextInput::make('council_category')->label('Council category')->maxLength(190),
                        TextInput::make('registration_number')->label('Council registration number')->maxLength(190),
                    ]),
                    Section::make('Registration periods')->description('Each historical period as active candidature, before registration or during an interruption. Council recognition is tracked separately.')
                        ->schema([CandidateResource::periodsRepeater()]),
                    ...($c->intake?->form ? FormBuilderSchema::components($c->intake->form, 'staff', 'staff') : []),
                ])
                ->action(function (array $data) use ($c) {
                    $this->service()->verifyIntake($c, auth()->user(), $data);
                    $this->done('Intake verified. Now record the decision.');
                }),

            Action::make('decide')->label('Record decision')->icon(Heroicon::OutlinedScale)->visible($manage && $c->intake)
                ->schema([
                    Select::make('decision_id')->label('Decision')->options(Decision::live()->ordered()->pluck('label', 'id'))->required()->live()->native(false),
                    Placeholder::make('what')->label('What happens')->content(function (Get $get) {
                        $d = Decision::find($get('decision_id'));

                        return $d ? (Decision::EFFECTS[$d->effect] ?? '').($d->next_action ? '. Opens: '.$d->next_action.' ('.$d->owner.($d->due_days ? ', due in '.$d->due_days.' days' : '').')' : '').'.' : '—';
                    }),
                    Textarea::make('note')->label('Note to the candidate')->rows(3)->helperText('E.g. the missing evidence and what to send. Added below the decision\'s message in the email.')
                        ->required(fn (Get $get) => in_array(Decision::find($get('decision_id'))?->effect, ['return', 'refer'], true)),
                    DatePicker::make('due_on')->label('Due date (optional)')->native(false)->displayFormat('d/m/Y')->helperText('Leave empty to use the decision\'s standard number of days.'),
                ])
                ->action(function (array $data) use ($c) {
                    if (! $c->intake_verified_at && Decision::find($data['decision_id'])?->effect === 'release') {
                        Notification::make()->title('Verify the intake first')->body('Release the plan once the stream, Council status and route are verified.')->warning()->send();

                        return;
                    }
                    $this->service()->decide($c, Decision::findOrFail($data['decision_id']), auth()->user(), $data['note'] ?? null, $data['due_on'] ?? null);
                    $this->done('Decision recorded and the candidate informed.');
                }),

            ActionGroup::make([
                Action::make('assign')->label('Assign mentor, supervisor or coordinator')->icon(Heroicon::OutlinedUserPlus)->visible($manage)
                    ->schema([
                        Select::make('role')->options(['mentor' => 'Mentor', 'workplace_supervisor' => 'Workplace supervisor', 'candidacy_coordinator' => 'Coordinator'])->required()->native(false)->live(),
                        Select::make('user_id')->label('Someone who already has an account')->searchable()
                            ->getSearchResultsUsing(fn (string $search) => User::where(fn ($q) => $q->where('name', 'like', "%$search%")->orWhere('email', 'like', "%$search%"))->limit(20)->get()->mapWithKeys(fn ($u) => [$u->id => $u->name.' · '.$u->email]))
                            ->getOptionLabelUsing(fn ($value) => User::find($value)?->email),
                        TextInput::make('email')->label('…or their email address')->email()->helperText('A new person gets an account and an email to set their password.')->required(fn (Get $get) => blank($get('user_id'))),
                        TextInput::make('name')->label('Their name')->maxLength(190),
                    ])
                    ->action(function (array $data) use ($c) {
                        $email = $data['user_id'] ? User::findOrFail($data['user_id'])->email : $data['email'];
                        $this->service()->assign($c, $data['role'], $email, $data['name'] ?? null, auth()->user());
                        $this->done('Assigned and informed by email.');
                    }),
                Action::make('council')->label('Add a readiness or Council record')->icon(Heroicon::OutlinedBuildingLibrary)->visible($manage)->modalWidth('3xl')
                    ->schema([
                        Grid::make(2)->schema([
                            Select::make('kind')->label('Record')->options(CandidateCouncilRecord::KINDS)->required()->live()->native(false),
                            Select::make('decision')->label('Readiness decision')->options(CandidateCouncilRecord::READINESS)->native(false)
                                ->visible(fn (Get $get) => $get('kind') === 'readiness')->required(fn (Get $get) => $get('kind') === 'readiness'),
                            TextInput::make('outcome')->label('Official outcome')->maxLength(190)->visible(fn (Get $get) => $get('kind') === 'outcome')->required(fn (Get $get) => $get('kind') === 'outcome'),
                            DatePicker::make('occurred_on')->label('Date')->native(false)->displayFormat('d/m/Y')->required()->default(today()),
                            TextInput::make('source')->label('Source')->placeholder('e.g. SACPCMP letter, Council portal, email from …')->maxLength(190)
                                ->required(fn (Get $get) => in_array($get('kind'), ['receipt', 'assessment', 'feedback', 'query', 'outcome'], true)),
                            TextInput::make('reference')->label('Council reference')->maxLength(190),
                            DatePicker::make('due_on')->label('Council deadline for the response')->native(false)->displayFormat('d/m/Y')->visible(fn (Get $get) => $get('kind') === 'query'),
                        ]),
                        Textarea::make('notes')->rows(3),
                        FileUpload::make('uploads')->label('Documents')->multiple()->disk('local')->directory('candidacy/'.$c->id.'/council')->maxSize(25600)->storeFileNamesIn('upload_names')->maxFiles(10),
                    ])
                    ->action(function (array $data) use ($c) {
                        $files = [];
                        foreach ((array) ($data['uploads'] ?? []) as $path) {
                            $files[(string) Str::uuid()] = ['path' => $path, 'name' => $data['upload_names'][$path] ?? basename($path), 'size' => Storage::disk('local')->size($path), 'mime' => Storage::disk('local')->mimeType($path)];
                        }
                        if (($data['kind'] ?? '') === 'outcome') {
                            $data['decision'] = $data['outcome'] ?? null;
                        }
                        $this->service()->councilRecord($c, auth()->user(), $data + ['files' => $files ?: null]);
                        $this->done('Recorded.');
                    }),
                Action::make('stage')->label('Mark a stage as done')->icon(Heroicon::OutlinedFlag)->visible($manage)
                    ->modalDescription('For stages set to be marked done by hand. Other stages follow from the records.')
                    ->schema([
                        Select::make('stage_id')->label('Stage')->options(Stage::live()->ordered()->where('completes_when', 'manual')->pluck('title', 'id'))->required()->native(false),
                        Textarea::make('note')->rows(2),
                    ])
                    ->action(function (array $data) use ($c) {
                        $this->service()->completeStage($c, Stage::findOrFail($data['stage_id']), auth()->user(), $data['note'] ?? null);
                        $this->done('Stage marked as done.');
                    }),
                Action::make('note')->label('Add a note or message')->icon(Heroicon::OutlinedChatBubbleLeftEllipsis)->visible($manage)
                    ->schema([
                        TextInput::make('title')->required()->maxLength(190),
                        Textarea::make('body')->rows(4),
                        Toggle::make('candidate_sees')->label('The candidate sees it on My candidacy'),
                        Toggle::make('email')->label('Also email it to the candidate')->visible(fn (Get $get) => (bool) $get('candidate_sees')),
                    ])
                    ->action(function (array $data) use ($c) {
                        $this->service()->event($c, 'note', $data['title'], $data['body'] ?? null, (bool) ($data['candidate_sees'] ?? false));
                        if (! empty($data['email']) && ! empty($data['candidate_sees'])) {
                            $this->service()->notify($c->user, 'council', $c, ['item' => $data['title'], 'reason' => (string) ($data['body'] ?? '')]);
                        }
                        $this->done('Saved.');
                    }),
                Action::make('remind')->label('Send a reminder about the next action')->icon(Heroicon::OutlinedBellAlert)->visible($manage)->requiresConfirmation()
                    ->action(function () use ($c) {
                        $next = app(Progress::class)->nextAction($c);
                        $to = $next ? ($next->owner ?? $this->service()->personFor($c, $next->owner_role)) : null;
                        if (! $to) {
                            Notification::make()->title('Nobody to remind')->body('The next action has no person assigned.')->warning()->send();

                            return;
                        }
                        $this->service()->notify($to, 'reminder', $c, ['item' => $next->title, 'due' => $next->due_on?->format('j M Y') ?? 'no date set']);
                        $next->forceFill(['reminded_at' => now()])->save();
                        $this->done('Reminder sent to '.$to->name.'.');
                    }),
                Action::make('pack')->label('Download readiness pack')->icon(Heroicon::OutlinedArchiveBoxArrowDown)->url(fn () => route('candidacy.case-pack', $c))->openUrlInNewTab(),
                Action::make('close')->label($c->status === 'open' ? 'Close the case' : 'Reopen the case')->icon($c->status === 'open' ? Heroicon::OutlinedLockClosed : Heroicon::OutlinedLockOpen)
                    ->color($c->status === 'open' ? 'danger' : 'gray')->visible($manage)
                    ->schema([Textarea::make('reason')->required()->rows(2)])
                    ->action(function (array $data) use ($c) {
                        $c->status === 'open' ? $this->service()->close($c, auth()->user(), $data['reason']) : $this->service()->reopen($c, auth()->user(), $data['reason']);
                        $this->done('Done.');
                    }),
            ])->label('More')->button()->color('gray')->icon(Heroicon::OutlinedEllipsisVertical),
            EditAction::make()->color('gray'),
        ];
    }
}
