<?php

namespace App\Filament\Candidacy\Resources\Candidates\RelationManagers;

use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Support\Str;

/** The audit trail: who did what, in which role, when, and the value before and after. It cannot be edited. */
class EventsRelationManager extends RelationManager
{
    protected static string $relationship = 'events';

    protected static ?string $title = 'History';

    public function isReadOnly(): bool
    {
        return true;
    }

    public function table(Table $table): Table
    {
        return $table->defaultSort('id', 'desc')->paginated([25, 50, 100])
            ->columns([
                TextColumn::make('created_at')->label('When')->dateTime('j M Y, H:i:s'),
                TextColumn::make('user.name')->label('Who')->placeholder('System')->description(fn ($record) => $record->role),
                TextColumn::make('title')->label('What')->weight('semibold')->wrap()->description(fn ($record) => $record->body ? Str::limit($record->body, 200) : null),
                TextColumn::make('old_value')->label('Before')->placeholder('—')->wrap(),
                TextColumn::make('new_value')->label('After')->placeholder('—')->wrap(),
                IconColumn::make('visible_to_candidate')->label('Candidate sees')->boolean(),
            ])
            ->filters([SelectFilter::make('type')->options([
                'change' => 'Changes to the case', 'decision' => 'Decisions', 'verified' => 'Intake verification', 'form' => 'Forms', 'evidence' => 'Evidence',
                'review' => 'Reviews', 'idp' => 'Development plan', 'council' => 'Council', 'mentoring' => 'Mentoring', 'session' => 'Sessions', 'action' => 'Actions', 'note' => 'Notes', 'case' => 'Case opened or closed', 'stage_completed' => 'Stages',
            ])]);
    }
}
