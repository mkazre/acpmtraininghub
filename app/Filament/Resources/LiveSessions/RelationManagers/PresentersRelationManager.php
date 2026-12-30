<?php

namespace App\Filament\Resources\LiveSessions\RelationManagers;

use App\Models\FormSubmission;
use App\Models\LiveSession;
use App\Models\SessionPresenter;
use App\Models\User;
use App\Services\ProgrammeSessions;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Actions\CreateAction;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

/** Who presents a session: booked from an application, or added by ACPM. Confirm, mark delivered, issue the certificate and letter. */
class PresentersRelationManager extends RelationManager
{
    protected static string $relationship = 'presenters';

    protected static ?string $title = 'Presenters';

    public function form(Schema $schema): Schema
    {
        return $schema->columns(2)->components([
            Select::make('user_id')->label('Account')->searchable()->native(false)
                ->getSearchResultsUsing(fn (string $search) => User::where(fn ($query) => $query->where('name', 'like', "%{$search}%")->orWhere('email', 'like', "%{$search}%"))->limit(30)->pluck('email', 'id'))
                ->getOptionLabelUsing(fn ($value) => User::find($value)?->email)
                ->helperText('Optional. With an account, the certificate shows in their My learning.')
                ->live()->afterStateUpdated(function ($state, $set, $get) {
                    if ($state && ($u = User::find($state))) {
                        $get('name') ?: $set('name', $u->name);
                        $get('email') ?: $set('email', $u->email);
                    }
                }),
            TextInput::make('name')->label('Name as it should appear')->required(),
            TextInput::make('email')->email(),
            TextInput::make('designation')->label('Professional designation')->placeholder('e.g. Pr CPM'),
            TextInput::make('organisation')->label('Position and organisation')->columnSpanFull(),
            Select::make('slot')->label('Presents')->options(ProgrammeSessions::SLOTS)->default('both')->required()->native(false),
            TextInput::make('topic')->label('Topic presented')->helperText('Leave empty to use the session\'s topic for that hour.'),
            Select::make('status')->options(SessionPresenter::STATUSES)->default('confirmed')->required()->native(false),
            TextInput::make('sort')->label('Order')->numeric()->default(0),
            Textarea::make('bio')->label('Short profile')->rows(4)->columnSpanFull(),
            FileUpload::make('photo_path')->label('Photo')->image()->disk('local')->directory('presenter-photos')->maxSize(5120),
            Toggle::make('show_publicly')->label('Show the name, profile and photo on the programme page')->inline(false)
                ->helperText('Only with the presenter\'s consent.'),
        ]);
    }

    public function table(Table $table): Table
    {
        $sessions = app(ProgrammeSessions::class);

        return $table
            ->reorderable('sort')
            ->defaultSort('sort')
            ->modifyQueryUsing(fn ($query) => $query->with(['certificate', 'submission']))
            ->columns([
                TextColumn::make('name')->weight('semibold')->description(fn (SessionPresenter $record) => collect([$record->designation, $record->organisation])->filter()->implode(' · ') ?: $record->email)->wrap(),
                TextColumn::make('slot')->label('Presents')->formatStateUsing(fn ($state) => ProgrammeSessions::SLOTS[$state] ?? $state)
                    ->description(fn (SessionPresenter $record) => $record->topic),
                TextColumn::make('status')->badge()->formatStateUsing(fn ($state) => SessionPresenter::STATUSES[$state] ?? $state)
                    ->color(fn ($state) => match ($state) {
                        'pending' => 'warning', 'delivered' => 'success', 'cancelled' => 'danger', default => 'info'
                    }),
                IconColumn::make('show_publicly')->label('On the page')->boolean(),
                TextColumn::make('certificate.number')->label('Certificate')->placeholder('—'),
            ])
            ->headerActions([
                Action::make('fromApplication')->label('Add from an application')->icon(Heroicon::OutlinedInboxArrowDown)
                    ->modalDescription('Fills in the presenter\'s details from their application form. Check them and save.')
                    ->schema([
                        Select::make('submission')->label('Application')->required()->searchable()->native(false)
                            ->options(fn () => $this->applications()),
                    ])
                    ->action(function (array $data) use ($sessions) {
                        $sub = FormSubmission::findOrFail($data['submission']);
                        $this->getOwnerRecord()->presenters()->firstOrCreate(['form_submission_id' => $sub->id], $sessions->presenterFromSubmission($sub) + ['status' => 'confirmed']);
                        Notification::make()->title('Presenter added')->success()->send();
                    }),
                CreateAction::make()->label('Add a presenter'),
            ])
            ->recordActions([
                Action::make('confirm')->label('Confirm')->icon(Heroicon::OutlinedCheck)->color('success')
                    ->visible(fn (SessionPresenter $record) => $record->status === 'pending')
                    ->action(fn (SessionPresenter $record) => $record->update(['status' => 'confirmed'])),
                Action::make('delivered')->label('Mark delivered')->icon(Heroicon::OutlinedCheckBadge)->color('success')
                    ->visible(fn (SessionPresenter $record) => in_array($record->status, ['pending', 'confirmed'], true))
                    ->requiresConfirmation()
                    ->modalDescription(fn () => ProgrammeSessions::setting($this->getOwnerRecord()->course, 'presenter_certificates') ? 'Their presenter certificate is issued at the same time.' : null)
                    ->action(function (SessionPresenter $record) use ($sessions) {
                        $record->update(['status' => 'delivered', 'delivered_at' => now()]);
                        if (ProgrammeSessions::setting($this->getOwnerRecord()->course, 'presenter_certificates')) {
                            $sessions->presenterCertificate($record->fresh());
                        }
                        Notification::make()->title('Marked as delivered')->success()->send();
                    }),
                ActionGroup::make([
                    EditAction::make(),
                    Action::make('certificate')->label(fn (SessionPresenter $record) => $record->certificate ? 'Download certificate' : 'Issue certificate')->icon(Heroicon::OutlinedTrophy)
                        ->visible(fn (SessionPresenter $record) => $record->status === 'delivered')
                        ->action(function (SessionPresenter $record) use ($sessions) {
                            $certificate = $sessions->presenterCertificate($record);

                            return redirect()->route('certificates.download', $certificate);
                        }),
                    Action::make('letter')->label('Contribution letter')->icon(Heroicon::OutlinedDocumentText)
                        ->visible(fn (SessionPresenter $record) => $record->status === 'delivered')
                        ->url(fn (SessionPresenter $record) => route('presenters.letter', $record))->openUrlInNewTab(),
                    Action::make('application')->label('View application')->icon(Heroicon::OutlinedEye)
                        ->visible(fn (SessionPresenter $record) => $record->form_submission_id)
                        ->modalContent(fn (SessionPresenter $record) => view('filament.form-answers', ['getRecord' => fn () => $record->submission]))
                        ->modalSubmitAction(false)->modalCancelActionLabel('Close'),
                    Action::make('cancel')->label('Cancel booking')->icon(Heroicon::OutlinedXMark)->color('danger')
                        ->visible(fn (SessionPresenter $record) => $record->status !== 'cancelled')
                        ->requiresConfirmation()->modalDescription('Frees the hour for someone else. The record is kept.')
                        ->action(fn (SessionPresenter $record) => $record->update(['status' => 'cancelled'])),
                    DeleteAction::make(),
                ]),
            ]);
    }

    /** Applications sent with the programme's presenter form, newest first. */
    private function applications(): array
    {
        /** @var LiveSession $session */
        $session = $this->getOwnerRecord();
        $formId = ProgrammeSessions::setting($session->course, 'presenter_form_id');

        return FormSubmission::with('user')->when($formId, fn ($query) => $query->where('form_definition_id', $formId))->latest()->limit(200)->get()
            ->mapWithKeys(fn ($s) => [$s->id => (($s->data['full_name'] ?? null) ?: $s->user?->name ?: 'Application').' · '.$s->created_at->format('j M Y')])->all();
    }
}
