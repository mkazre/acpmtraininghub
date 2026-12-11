<?php

namespace App\Filament\Resources\Activities;

use App\Filament\Resources\Activities\Pages\ListActivities;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Infolists\Components\KeyValueEntry;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Spatie\Activitylog\Models\Activity;

class ActivityResource extends Resource
{
    protected static ?string $model = Activity::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedClock;

    protected static string|\UnitEnum|null $navigationGroup = 'System';

    protected static ?string $navigationLabel = 'Activity log';

    protected static ?int $navigationSort = 1;

    public static function canCreate(): bool
    {
        return false;
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('created_at', 'desc')
            ->modifyQueryUsing(fn ($query) => $query->with('causer'))
            ->columns([
                TextColumn::make('created_at')->label('When')->dateTime('j M Y H:i')->description(fn ($record) => $record->created_at->diffForHumans()),
                TextColumn::make('causer.name')->label('Who')->placeholder('System'),
                TextColumn::make('event')->badge()->color(fn ($state) => match ($state) { 'created' => 'success', 'deleted' => 'danger', default => 'gray' }),
                TextColumn::make('subject_type')->label('What')->formatStateUsing(fn ($state) => class_basename((string) $state))
                    ->description(fn ($record) => $record->subject?->title ?? $record->subject?->name ?? $record->subject?->number ?? ('#'.$record->subject_id)),
                TextColumn::make('description')->toggleable(),
            ])
            ->filters([
                SelectFilter::make('event')->options(['created' => 'Created', 'updated' => 'Updated', 'deleted' => 'Deleted']),
                SelectFilter::make('subject_type')->label('Type')->options(fn () => Activity::distinct()->pluck('subject_type')->filter()->mapWithKeys(fn ($t) => [$t => class_basename($t)])),
            ])
            ->recordActions([
                Action::make('changes')->icon(Heroicon::OutlinedEye)->modalSubmitAction(false)
                    ->schema([
                        KeyValueEntry::make('properties.old')->label('Before')->state(fn ($record) => collect($record->properties['old'] ?? [])->map(fn ($v) => is_scalar($v) ? (string) $v : json_encode($v))->all()),
                        KeyValueEntry::make('properties.attributes')->label('After')->state(fn ($record) => collect($record->properties['attributes'] ?? [])->map(fn ($v) => is_scalar($v) ? (string) $v : json_encode($v))->all()),
                    ]),
            ]);
    }

    public static function getPages(): array
    {
        return ['index' => ListActivities::route('/')];
    }
}
