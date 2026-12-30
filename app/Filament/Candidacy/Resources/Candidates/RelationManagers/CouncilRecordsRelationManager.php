<?php

namespace App\Filament\Candidacy\Resources\Candidates\RelationManagers;

use App\Models\CandidateCouncilRecord;
use App\Services\Candidacy\Access;
use Filament\Actions\DeleteAction;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Support\HtmlString;

/** Readiness decisions and everything to and from the Council, each with its own date and source. Add them with "More" at the top. */
class CouncilRecordsRelationManager extends RelationManager
{
    protected static string $relationship = 'councilRecords';

    protected static ?string $title = 'Readiness and Council';

    public function isReadOnly(): bool
    {
        return ! Access::canManage(auth()->user());
    }

    public function table(Table $table): Table
    {
        return $table->defaultSort('occurred_on', 'desc')
            ->description('Add a record with "More" at the top of the page.')
            ->columns([
                TextColumn::make('occurred_on')->label('Date')->date('j M Y'),
                TextColumn::make('kind')->label('Record')->formatStateUsing(fn ($state) => CandidateCouncilRecord::KINDS[$state] ?? $state)->weight('semibold'),
                TextColumn::make('decision')->formatStateUsing(fn ($state) => CandidateCouncilRecord::READINESS[$state] ?? $state)->placeholder('—'),
                TextColumn::make('source')->placeholder('—'),
                TextColumn::make('reference')->placeholder('—'),
                TextColumn::make('notes')->wrap()->limit(120)->placeholder('—'),
                TextColumn::make('files')->label('Documents')->state(fn (CandidateCouncilRecord $r) => $r->files ? new HtmlString(collect($r->files)->map(fn ($f, $id) => '<a class="underline" target="_blank" href="'.e(route('candidacy.file', ['council', $r->id, $id])).'">'.e($f['name'] ?? 'file').'</a>')->implode('<br>')) : null)->placeholder('—'),
                TextColumn::make('user.name')->label('Recorded by')->toggleable(isToggledHiddenByDefault: true),
            ])
            ->recordActions([DeleteAction::make()->modalDescription('The history keeps a line saying it was recorded.')]);
    }
}
