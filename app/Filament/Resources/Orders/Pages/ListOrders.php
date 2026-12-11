<?php

namespace App\Filament\Resources\Orders\Pages;

use App\Filament\Resources\Orders\OrderResource;
use App\Models\Order;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\Tabs\Tab;

class ListOrders extends ListRecords
{
    protected static string $resource = OrderResource::class;

    public function getTabs(): array
    {
        return [
            'all' => Tab::make('All'),
            'paid' => Tab::make('Paid')->modifyQueryUsing(fn ($query) => $query->where('status', 'paid'))->badge(Order::where('status', 'paid')->count()),
            'pending' => Tab::make('Pending')->modifyQueryUsing(fn ($query) => $query->where('status', 'pending'))->badge(Order::where('status', 'pending')->count())->badgeColor('warning'),
            'refunded' => Tab::make('Refunded')->modifyQueryUsing(fn ($query) => $query->whereIn('status', ['refunded', 'partially_refunded'])),
            'failed' => Tab::make('Failed / cancelled')->modifyQueryUsing(fn ($query) => $query->whereIn('status', ['failed', 'cancelled'])),
        ];
    }
}
