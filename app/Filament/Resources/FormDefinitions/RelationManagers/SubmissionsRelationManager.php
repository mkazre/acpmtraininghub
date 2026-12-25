<?php

namespace App\Filament\Resources\FormDefinitions\RelationManagers;

use App\Models\FormSubmission;
use App\Support\FormEngine;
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
                TextColumn::make('summary')->state(fn (FormSubmission $r) => $r->user?->name ? $r->user->name.' · '.$r->user->email : (collect($r->data)->only(['name', 'full_name', 'email', 'subject'])->filter(fn ($v) => is_string($v))->implode(' · ') ?: collect($r->data)->first(fn ($v) => is_string($v))))
                    ->weight(fn (FormSubmission $r) => $r->read_at ? 'normal' : 'bold')->wrap(),
                TextColumn::make('created_at')->label('Received')->since()->sortable(),
                TextColumn::make('read_at')->label('Status')->badge()->state(fn ($record) => $record->read_at ? 'Read' : 'New')->color(fn ($state) => $state === 'New' ? 'warning' : 'gray'),
            ])
            ->headerActions([
                Action::make('export')->label('Export CSV')->icon(Heroicon::OutlinedArrowDownTray)->color('gray')
                    ->action(function () {
                        $subs = $this->getOwnerRecord()->submissions()->latest()->get();
                        $form = $this->getOwnerRecord();
                        $rows = $subs->map(fn ($s) => ['Received' => (string) $s->created_at, 'Learner' => $s->user?->name, 'Account email' => $s->user?->email] + FormEngine::readable($form, (array) $s->data));
                        $keys = $rows->flatMap(fn ($r) => array_keys($r))->unique()->values();

                        return response()->streamDownload(function () use ($rows, $keys) {
                            $o = fopen('php://output', 'w');
                            fputcsv($o, $keys->all());
                            foreach ($rows as $r) {
                                fputcsv($o, $keys->map(fn ($k) => $r[$k] ?? '')->all());
                            }
                        }, $this->getOwnerRecord()->slug.'-submissions.csv');
                    }),
            ])
            ->recordActions([
                Action::make('view')->icon(Heroicon::OutlinedEye)->modalSubmitAction(false)
                    ->schema([
                        KeyValueEntry::make('answers')->hiddenLabel()->state(fn (FormSubmission $r) => FormEngine::readable($r->form, (array) $r->data))->keyLabel('Question')->valueLabel('Answer'),
                        TextEntry::make('user.name')->label('Learner')->placeholder('Not signed in'),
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
