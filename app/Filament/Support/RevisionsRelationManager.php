<?php

namespace App\Filament\Support;

use App\Models\PageRevision;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

/** Revision history (last 50) with one-click restore, shared by pages, posts, templates and blocks. */
class RevisionsRelationManager extends RelationManager
{
    protected static string $relationship = 'revisions';

    protected static ?string $title = 'Revision history';

    public function table(Table $table): Table
    {
        return $table
            ->defaultSort('created_at', 'desc')
            ->modifyQueryUsing(fn ($query) => $query->with('user'))
            ->columns([
                TextColumn::make('created_at')->label('Saved')->dateTime('j M Y, H:i')->description(fn ($record) => $record->created_at->diffForHumans()),
                TextColumn::make('user.name')->label('By')->placeholder('System'),
                TextColumn::make('note')->placeholder('—'),
                TextColumn::make('size')->label('Size')->state(fn ($record) => number_format(strlen((string) ($record->html ?? $record->body)) / 1024, 1).' KB')->color('gray'),
            ])
            ->recordActions([
                Action::make('restore')->icon(Heroicon::OutlinedArrowUturnLeft)->requiresConfirmation()
                    ->modalDescription('The current version is saved as a revision first, so you can always undo this.')
                    ->action(function (PageRevision $r) {
                        $this->getOwnerRecord()->restoreRevision($r);
                        Notification::make()->title('Revision restored')->success()->send();
                    }),
            ]);
    }
}
