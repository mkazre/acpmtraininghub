<?php

namespace App\Filament\Resources\Courses\RelationManagers;

use App\Filament\Resources\LiveSessions\LiveSessionResource;
use Filament\Actions\CreateAction;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class LiveSessionsRelationManager extends RelationManager
{
    protected static string $relationship = 'liveSessions';

    protected static ?string $title = 'Live sessions';

    public function form(Schema $schema): Schema
    {
        return LiveSessionResource::form($schema);
    }

    public function table(Table $table): Table
    {
        return $table
            ->defaultSort('starts_at', 'desc')
            ->columns([
                TextColumn::make('title')->weight('semibold'),
                TextColumn::make('starts_at')->dateTime('D j M Y, H:i')->sortable(),
                TextColumn::make('venue')->placeholder('Online'),
                TextColumn::make('cpd_credits')->label('CPD'),
                TextColumn::make('attendance_count')->counts('attendance')->label('Attendees'),
            ])
            ->headerActions([CreateAction::make()])
            ->recordActions([EditAction::make(), DeleteAction::make()]);
    }
}
