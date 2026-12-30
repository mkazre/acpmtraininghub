<?php

namespace App\Filament\Candidacy\Resources\Candidates\RelationManagers;

use App\Models\CandidateMeeting;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

/** Mentoring meetings, as the candidate and mentor record them on the website. */
class MeetingsRelationManager extends RelationManager
{
    protected static string $relationship = 'meetings';

    protected static ?string $title = 'Mentoring';

    public function isReadOnly(): bool
    {
        return true;
    }

    public function table(Table $table): Table
    {
        return $table->defaultSort('scheduled_at', 'desc')
            ->description(fn () => ($a = $this->getOwnerRecord()->mentoring_agreement) ? 'Mentoring agreement: '.(! empty($a['candidate_confirmed_at']) ? 'confirmed by the candidate' : 'not confirmed by the candidate').', '.(! empty($a['mentor_confirmed_at']) ? 'confirmed by the mentor' : 'not confirmed by the mentor').(! empty($a['rhythm']) ? '. Rhythm: '.$a['rhythm'] : '').'.' : 'No mentoring agreement yet.')
            ->columns([
                TextColumn::make('scheduled_at')->label('When')->dateTime('j M Y, H:i'),
                TextColumn::make('status')->badge()->formatStateUsing(fn ($state) => CandidateMeeting::STATUSES[$state] ?? $state),
                TextColumn::make('mentor.name')->label('Mentor')->placeholder('—'),
                TextColumn::make('agenda')->wrap()->limit(100)->placeholder('—'),
                TextColumn::make('agreed_actions')->label('Agreed actions')->wrap()->limit(100)->placeholder('—'),
            ]);
    }
}
