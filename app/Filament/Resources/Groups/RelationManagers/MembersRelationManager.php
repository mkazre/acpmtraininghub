<?php

namespace App\Filament\Resources\Groups\RelationManagers;

use App\Services\EnrolmentService;
use Filament\Actions\AttachAction;
use Filament\Actions\DetachAction;
use Filament\Actions\DetachBulkAction;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class MembersRelationManager extends RelationManager
{
    protected static string $relationship = 'members';

    public function table(Table $table): Table
    {
        return $table
            ->recordTitleAttribute('name')
            ->columns([
                TextColumn::make('name')->searchable()->description(fn ($record) => $record->email),
                TextColumn::make('last_activity_at')->label('Last active')->since()->placeholder('Never'),
            ])
            ->headerActions([
                AttachAction::make()->label('Add member')->preloadRecordSelect()->recordSelectSearchColumns(['name', 'email'])->multiple()
                    ->after(function (EnrolmentService $svc) {
                        foreach ($this->getOwnerRecord()->courses as $course) {
                            $svc->enrolGroup($this->getOwnerRecord(), $course);
                        }
                    }),
            ])
            ->recordActions([DetachAction::make()->label('Remove')])
            ->toolbarActions([DetachBulkAction::make()]);
    }
}
