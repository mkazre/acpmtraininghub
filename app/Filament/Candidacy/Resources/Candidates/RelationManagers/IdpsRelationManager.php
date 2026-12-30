<?php

namespace App\Filament\Candidacy\Resources\Candidates\RelationManagers;

use App\Models\CandidateIdp;
use App\Services\Candidacy\Access;
use App\Services\Candidacy\CandidacyService;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Textarea;
use Filament\Infolists\Components\ViewEntry;
use Filament\Notifications\Notification;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

/** Every version of the Individual Development Plan (Form 02). */
class IdpsRelationManager extends RelationManager
{
    protected static string $relationship = 'idps';

    protected static ?string $title = 'Development plans';

    public function isReadOnly(): bool
    {
        return ! Access::canManage(auth()->user());
    }

    public function table(Table $table): Table
    {
        $service = app(CandidacyService::class);
        $manage = Access::canManage(auth()->user());

        return $table->defaultSort('version', 'desc')
            ->columns([
                TextColumn::make('version')->label('Version')->weight('semibold'),
                TextColumn::make('status')->badge()->formatStateUsing(fn ($state) => CandidateIdp::STATUSES[$state] ?? $state)
                    ->color(fn ($state) => match ($state) {
                        'agreed' => 'success', 'returned' => 'danger', 'submitted' => 'warning', default => 'gray'
                    }),
                TextColumn::make('assigned')->label('Areas assigned')->state(fn (CandidateIdp $i) => count($i->assignedCompetencyIds())),
                TextColumn::make('actions_count')->counts('actions')->label('Actions'),
                TextColumn::make('submitted_at')->label('Submitted')->date('j M Y')->placeholder('—'),
                TextColumn::make('agreed_at')->label('Agreed')->date('j M Y')->placeholder('—')->description(fn (CandidateIdp $i) => $i->agreedBy?->name),
                TextColumn::make('review_on')->label('Review')->date('j M Y')->placeholder('—'),
            ])
            ->recordActions([
                Action::make('view')->label('Open')->icon(Heroicon::OutlinedEye)->modalWidth('5xl')->slideOver()->modalSubmitAction(false)
                    ->schema([ViewEntry::make('plan')->hiddenLabel()->view('filament.candidacy.idp')]),
                Action::make('agree')->label('Agree')->icon(Heroicon::OutlinedCheckBadge)->visible(fn (CandidateIdp $i) => $manage && $i->status === 'submitted')
                    ->schema([DatePicker::make('review_on')->label('Next review')->native(false)->displayFormat('d/m/Y')->required()->minDate(today()->addDay()), Textarea::make('note')->rows(2)])
                    ->action(function (CandidateIdp $i, array $data) use ($service) {
                        $service->agreeIdp($i, auth()->user(), $data['note'] ?? null, $data['review_on']);
                        Notification::make()->title('Plan agreed')->success()->send();
                    }),
                Action::make('return')->label('Return')->icon(Heroicon::OutlinedArrowUturnLeft)->color('gray')->visible(fn (CandidateIdp $i) => $manage && $i->status === 'submitted')
                    ->schema([Textarea::make('reason')->required()->rows(3)])
                    ->action(fn (CandidateIdp $i, array $data) => $service->returnIdp($i, auth()->user(), $data['reason'])),
                Action::make('version')->label('Start a new version')->icon(Heroicon::OutlinedDocumentDuplicate)->color('gray')->requiresConfirmation()
                    ->visible(fn (CandidateIdp $i) => $manage && $i->status === 'agreed' && $i->version === (int) $this->getOwnerRecord()->idps()->max('version'))
                    ->action(fn () => $service->newIdpVersion($this->getOwnerRecord(), auth()->user())),
            ]);
    }
}
