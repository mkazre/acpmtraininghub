<?php

namespace App\Filament\Resources\StaffAlerts;

use App\Filament\Concerns\AdminOnly;
use App\Filament\Resources\StaffAlerts\Pages\ListStaffAlerts;
use App\Models\StaffAlert;
use App\Support\AlertEvents;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;

/** Every message to ACPM staff of the last six months: what, to whom, and whether it was sent. */
class StaffAlertResource extends Resource
{
    use AdminOnly;

    protected static ?string $model = StaffAlert::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedClock;

    protected static string|\UnitEnum|null $navigationGroup = 'System';

    protected static ?string $navigationLabel = 'Notification history';

    protected static ?string $pluralModelLabel = 'Notification history';

    protected static ?string $slug = 'notification-history';

    protected static ?int $navigationSort = 1;

    public static function canCreate(): bool
    {
        return false;
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('id', 'desc')
            ->columns([
                TextColumn::make('created_at')->label('When')->dateTime('j M Y H:i')->sortable(),
                TextColumn::make('subject')->label('What happened')->searchable()->wrap()->weight('semibold')
                    ->description(fn (StaffAlert $r) => $r->event_label.($r->times > 1 ? ', '.$r->times.' times' : '')),
                TextColumn::make('recipients')->label('To')->badge()->color('gray')->limitList(2)->expandableLimitedList(),
                TextColumn::make('mode')->label('Sending')->formatStateUsing(fn ($state) => AlertEvents::MODES[$state] ?? $state)->toggleable(),
                TextColumn::make('status')->badge()->formatStateUsing(fn (StaffAlert $r) => $r->status === 'queued' && $r->mode === 'daily' ? 'In the next summary' : StaffAlert::STATUSES[$r->status] ?? $r->status)
                    ->color(fn ($state) => ['sent' => 'success', 'failed' => 'danger'][$state] ?? 'warning')->tooltip(fn (StaffAlert $r) => $r->error),
            ])
            ->filters([
                SelectFilter::make('event')->label('Kind')->options(AlertEvents::options())->searchable(),
                SelectFilter::make('status')->options(StaffAlert::STATUSES),
            ])
            ->recordActions([
                Action::make('details')->icon(Heroicon::OutlinedEye)->modalHeading(fn (StaffAlert $r) => $r->subject)->modalSubmitAction(false)->modalCancelActionLabel('Close')
                    ->modalContent(fn (StaffAlert $r) => view('filament.staff-alert', ['alert' => $r])),
            ])
            ->emptyStateHeading('Nothing yet')->emptyStateDescription('Messages to ACPM staff will be listed here.');
    }

    public static function getPages(): array
    {
        return ['index' => ListStaffAlerts::route('/')];
    }
}
