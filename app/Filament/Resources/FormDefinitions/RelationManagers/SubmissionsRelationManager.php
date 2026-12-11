<?php

namespace App\Filament\Resources\FormDefinitions\RelationManagers;

use App\Models\FormSubmission;
use Filament\Actions\Action;
use Filament\Actions\BulkAction;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Infolists\Components\KeyValueEntry;
use Filament\Infolists\Components\TextEntry;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Collection;

class SubmissionsRelationManager extends RelationManager
{
    protected static string $relationship = 'submissions';

    public function table(Table $table): Table
    {
        return $table
            ->defaultSort('created_at', 'desc')
            ->columns([
                TextColumn::make('summary')->state(fn (FormSubmission $r) => collect($r->data)->only(['name', 'full_name', 'email', 'subject'])->implode(' · ') ?: collect($r->data)->first())
                    ->weight(fn (FormSubmission $r) => $r->read_at ? 'normal' : 'bold')->wrap(),
                TextColumn::make('created_at')->label('Received')->since()->sortable(),
                TextColumn::make('read_at')->label('Status')->badge()->state(fn ($record) => $record->read_at ? 'Read' : 'New')->color(fn ($state) => $state === 'New' ? 'warning' : 'gray'),
            ])
            ->headerActions([
                Action::make('export')->label('Export CSV')->icon(Heroicon::OutlinedArrowDownTray)->color('gray')
                    ->action(function () {
                        $subs = $this->getOwnerRecord()->submissions()->latest()->get();
                        $keys = $subs->flatMap(fn ($state) => array_keys($state->data ?? []))->unique()->values();

                        return response()->streamDownload(function () use ($subs, $keys) {
                            $o = fopen('php://output', 'w');
                            fputcsv($o, array_merge(['Received'], $keys->all()));
                            foreach ($subs as $s) {
                                fputcsv($o, array_merge([$s->created_at], $keys->map(fn ($k) => is_array($s->data[$k] ?? null) ? implode(', ', $s->data[$k]) : ($s->data[$k] ?? ''))->all()));
                            }
                        }, $this->getOwnerRecord()->slug.'-submissions.csv');
                    }),
            ])
            ->recordActions([
                Action::make('view')->icon(Heroicon::OutlinedEye)->modalSubmitAction(false)
                    ->schema([
                        KeyValueEntry::make('data')->hiddenLabel(),
                        TextEntry::make('created_at')->label('Received')->dateTime('j M Y, H:i'),
                        TextEntry::make('ip')->label('IP address'),
                    ])
                    ->after(fn (FormSubmission $r) => $r->read_at ?: $r->update(['read_at' => now()]))
                    ->mountUsing(fn (FormSubmission $r) => $r->read_at ?: $r->update(['read_at' => now()])),
                DeleteAction::make(),
            ])
            ->toolbarActions([
                BulkAction::make('read')->label('Mark read')->action(fn (Collection $r) => $r->each->update(['read_at' => now()])),
                DeleteBulkAction::make(),
            ]);
    }
}
