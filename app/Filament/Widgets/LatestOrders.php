<?php

namespace App\Filament\Widgets;

use App\Filament\Resources\Orders\OrderResource;
use App\Models\Order;
use App\Support\Money;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Filament\Widgets\TableWidget;

class LatestOrders extends TableWidget
{
    protected static ?int $sort = 5;

    protected static ?string $heading = 'Latest orders';

    public function table(Table $table): Table
    {
        return $table
            ->query(Order::query()->with('user')->latest())
            ->paginated([5])
            ->columns([
                TextColumn::make('number')->weight('semibold')->url(fn (Order $r) => OrderResource::getUrl('view', ['record' => $r]))
                    ->description(fn (Order $r) => $r->user?->name),
                TextColumn::make('total_cents')->label('Total')->formatStateUsing(fn ($state) => Money::format($state))->alignEnd(),
                TextColumn::make('status')->badge()->color(fn ($state) => OrderResource::statusColor($state)),
            ]);
    }
}
