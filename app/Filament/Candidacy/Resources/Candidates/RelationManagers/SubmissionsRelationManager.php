<?php

namespace App\Filament\Candidacy\Resources\Candidates\RelationManagers;

use App\Filament\Support\FormBuilderSchema;
use App\Models\FormSubmission;
use App\Services\Candidacy\Access;
use App\Services\Candidacy\CandidacyService;
use App\Support\FormEngine;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Infolists\Components\ViewEntry;
use Filament\Notifications\Notification;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

/** Every version of every programme form the candidate sent, with review. */
class SubmissionsRelationManager extends RelationManager
{
    protected static string $relationship = 'submissions';

    protected static ?string $title = 'Forms';

    public function isReadOnly(): bool
    {
        return ! Access::canManage(auth()->user());
    }

    public function table(Table $table): Table
    {
        $manage = Access::canManage(auth()->user());

        return $table->defaultSort('id', 'desc')
            ->columns([
                TextColumn::make('form')->label('Form')->state(fn (FormSubmission $s) => $s->candidacyForm?->label() ?? $s->form?->name)->weight('semibold'),
                TextColumn::make('created_at')->label('Received')->dateTime('j M Y, H:i'),
                TextColumn::make('status')->badge()->formatStateUsing(fn ($state) => FormSubmission::STATUSES[$state] ?? $state)
                    ->color(fn ($state) => match ($state) {
                        'accepted' => 'success', 'returned' => 'danger', 'submitted' => 'warning', default => 'gray'
                    }),
                TextColumn::make('reviewer.name')->label('Reviewed by')->placeholder('—')->description(fn (FormSubmission $s) => $s->review_note),
            ])
            ->recordActions([
                Action::make('view')->label('Open')->icon(Heroicon::OutlinedEye)->modalWidth('5xl')->modalSubmitAction(false)->slideOver()
                    ->schema([ViewEntry::make('answers')->hiddenLabel()->view('filament.candidacy.submission')]),
                Action::make('staff')->label('ACPM review fields')->icon(Heroicon::OutlinedPencilSquare)->color('gray')->modalWidth('4xl')->slideOver()
                    ->visible(fn (FormSubmission $s) => $manage && $s->form && FormEngine::hasStaffFields($s->form))
                    ->fillForm(fn (FormSubmission $s) => ['staff' => (array) $s->staff_data])
                    ->schema(fn (FormSubmission $s) => FormBuilderSchema::components($s->form, 'staff', 'staff'))
                    ->action(function (FormSubmission $s, array $data) {
                        $s->update(['staff_data' => (array) ($data['staff'] ?? [])]);
                        Notification::make()->title('Saved')->success()->send();
                    }),
                Action::make('review')->label('Accept or return')->icon(Heroicon::OutlinedCheckBadge)
                    ->visible(fn (FormSubmission $s) => $manage && $s->status === 'submitted' && ! $s->candidacyForm?->is_intake)
                    ->schema([
                        Select::make('decision')->options(['accepted' => 'Accept', 'returned' => 'Return with reasons'])->required()->native(false)->live(),
                        Textarea::make('reason')->label('Reasons / comments')->rows(3)->required(fn (Get $get) => $get('decision') === 'returned'),
                    ])
                    ->action(function (FormSubmission $s, array $data) {
                        app(CandidacyService::class)->reviewSubmission($s, auth()->user(), $data['decision'], $data['reason'] ?? null);
                        Notification::make()->title('Recorded and the candidate informed')->success()->send();
                    }),
            ]);
    }
}
