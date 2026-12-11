<?php

namespace App\Filament\Resources\Users\RelationManagers;

use Filament\Actions\DeleteAction;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class EnrolmentsRelationManager extends RelationManager
{
    protected static string $relationship = 'enrolments';

    protected static ?string $title = 'Programmes';

    public function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn ($query) => $query->with('course'))
            ->columns([
                TextColumn::make('course.title')->label('Programme')->wrap()->weight('semibold'),
                TextColumn::make('source')->badge()->color('gray'),
                TextColumn::make('progress_percent')->label('Progress')->suffix('%'),
                TextColumn::make('enrolled_at')->date('j M Y'),
                TextColumn::make('completed_at')->date('j M Y')->placeholder('—'),
                TextColumn::make('expires_at')->date('j M Y')->placeholder('Lifetime'),
            ])
            ->recordActions([DeleteAction::make()->label('Unenrol')]);
    }
}
