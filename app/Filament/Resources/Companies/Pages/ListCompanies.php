<?php

namespace App\Filament\Resources\Companies\Pages;

use App\Filament\Resources\Companies\CompanyResource;
use App\Models\Company;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\Tabs\Tab;

class ListCompanies extends ListRecords
{
    protected static string $resource = CompanyResource::class;

    public function getTabs(): array
    {
        return [
            'accounts' => Tab::make('Corporate accounts')->badge(Company::accounts()->count())->modifyQueryUsing(fn ($query) => $query->accounts()),
            'members' => Tab::make('Corporate members')->badge(Company::whereIn('membership_status', ['active', 'due'])->count())->badgeColor('success')->modifyQueryUsing(fn ($query) => $query->whereIn('membership_status', ['active', 'due'])),
            'lapsed' => Tab::make('Former corporate members')->badge(Company::where('membership_status', 'lapsed')->count())->badgeColor('gray')->modifyQueryUsing(fn ($query) => $query->where('membership_status', 'lapsed')),
            'all' => Tab::make('All companies')->badge(Company::count())->badgeColor('gray'),
        ];
    }

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()];
    }
}
