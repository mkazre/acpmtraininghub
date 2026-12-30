<?php

namespace App\Filament\Candidacy\Resources\Candidates\RelationManagers;

use App\Models\CandidateEvidence;
use App\Models\CandidateReview;
use App\Services\Candidacy\Access;
use App\Services\Candidacy\CandidacyService;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Infolists\Components\ViewEntry;
use Filament\Notifications\Notification;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

/** The portfolio: practical and learning evidence, its revisions and every decision on it. Drafts stay private to the candidate. */
class EvidenceRelationManager extends RelationManager
{
    protected static string $relationship = 'evidence';

    protected static ?string $title = 'Evidence';

    public function isReadOnly(): bool
    {
        return ! Access::canManage(auth()->user());
    }

    public function table(Table $table): Table
    {
        $service = app(CandidacyService::class);

        return $table->modifyQueryUsing(fn (Builder $query) => $query->where('status', '!=', 'draft'))->defaultSort('submitted_at', 'desc')
            ->columns([
                TextColumn::make('id')->label('#'),
                TextColumn::make('title')->weight('semibold')->wrap()->description(fn (CandidateEvidence $e) => collect([$e->project, $e->employer])->filter()->implode(' · ')),
                TextColumn::make('kind')->formatStateUsing(fn ($state) => CandidateEvidence::KINDS[$state] ?? $state),
                TextColumn::make('hours')->placeholder('—'),
                TextColumn::make('status')->badge()->formatStateUsing(fn ($state) => CandidateEvidence::STATUSES[$state] ?? $state)
                    ->color(fn ($state) => match ($state) {
                        'accepted', 'mentor_reviewed' => 'success', 'returned' => 'danger', 'submitted', 'supervisor_verified' => 'warning', default => 'gray'
                    }),
                TextColumn::make('revision'),
                TextColumn::make('holder')->label('With')->state(fn (CandidateEvidence $e) => $e->holder()),
                TextColumn::make('submitted_at')->label('Submitted')->since()->description(fn (CandidateEvidence $e) => $e->submitted_at && in_array($e->status, ['submitted', 'supervisor_verified', 'mentor_reviewed']) ? (int) $e->submitted_at->diffInDays(now()).' days outstanding' : null),
            ])
            ->filters([
                SelectFilter::make('kind')->options(CandidateEvidence::KINDS),
                SelectFilter::make('status')->options(collect(CandidateEvidence::STATUSES)->except('draft')),
            ])
            ->recordActions([
                Action::make('view')->label('Open')->icon(Heroicon::OutlinedEye)->modalWidth('4xl')->slideOver()->modalSubmitAction(false)
                    ->schema([ViewEntry::make('detail')->hiddenLabel()->view('filament.candidacy.evidence')]),
                Action::make('decide')->label('Record decision')->icon(Heroicon::OutlinedCheckBadge)
                    ->visible(fn (CandidateEvidence $e) => (bool) $service->allowedDecisions($e, auth()->user()))
                    ->schema(fn (CandidateEvidence $e) => [
                        Select::make('decision')->options(collect($service->allowedDecisions($e, auth()->user()))->mapWithKeys(fn ($d) => [$d => CandidateReview::DECISIONS[$d] ?? $d]))->required()->native(false)->live(),
                        Textarea::make('observed')->label('Observed / comments')->rows(3),
                        Textarea::make('reasons')->rows(3)->required(fn (Get $get) => $get('decision') === 'returned'),
                        DatePicker::make('decided_on')->label('Date of decision')->native(false)->displayFormat('d/m/Y')->default(today())->maxDate(today())->required(),
                    ])
                    ->action(function (CandidateEvidence $e, array $data) use ($service) {
                        $service->reviewEvidence($e, auth()->user(), $data['decision'], $data['observed'] ?? null, $data['reasons'] ?? null, $data['decided_on']);
                        Notification::make()->title('Decision recorded')->success()->send();
                    }),
                Action::make('reopen')->label('Reopen')->icon(Heroicon::OutlinedArrowUturnLeft)->color('gray')
                    ->visible(fn (CandidateEvidence $e) => Access::canManage(auth()->user()) && in_array($e->status, ['supervisor_verified', 'mentor_reviewed', 'accepted']))
                    ->modalDescription('The candidate can change it and submit a new revision, which gets a new review. The earlier decisions stay on record.')
                    ->schema([Textarea::make('reason')->required()->rows(2)])
                    ->action(fn (CandidateEvidence $e, array $data) => $service->reopenEvidence($e, auth()->user(), $data['reason'])),
            ]);
    }
}
