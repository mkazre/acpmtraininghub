<?php

namespace App\Filament\Resources\ContentAccessLogs;

use App\Filament\Resources\ContentAccessLogs\Pages\ListContentAccessLogs;
use App\Models\ContentAccessLog;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;

/** Copy-protection audit trail: downloads, copy/print attempts, devtools, multi-session kicks. */
class ContentAccessLogResource extends Resource
{
    protected static ?string $model = ContentAccessLog::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedShieldExclamation;

    protected static string|\UnitEnum|null $navigationGroup = 'System';

    protected static ?string $navigationLabel = 'Content protection log';

    protected static ?int $navigationSort = 2;

    public static function canCreate(): bool
    {
        return false;
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('created_at', 'desc')
            ->modifyQueryUsing(fn ($query) => $query->with('user'))
            ->columns([
                TextColumn::make('created_at')->label('When')->dateTime('j M Y H:i:s')->sortable(),
                TextColumn::make('user.name')->label('Learner')->searchable()->description(fn ($record) => $record->user?->email),
                TextColumn::make('event')->badge()->color(fn ($state) => in_array($state, ['download', 'view']) ? 'gray' : 'danger'),
                TextColumn::make('subject')->wrap()->limit(80),
                TextColumn::make('ip')->label('IP')->toggleable(),
                TextColumn::make('user_agent')->limit(40)->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([SelectFilter::make('event')->options(fn () => ContentAccessLog::distinct()->pluck('event', 'event'))]);
    }

    public static function getPages(): array
    {
        return ['index' => ListContentAccessLogs::route('/')];
    }
}
