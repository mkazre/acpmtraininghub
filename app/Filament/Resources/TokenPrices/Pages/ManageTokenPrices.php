<?php

namespace App\Filament\Resources\TokenPrices\Pages;

use App\Filament\Resources\TokenPrices\TokenPriceResource;
use App\Models\Product;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;
use Illuminate\Support\Str;

class ManageTokenPrices extends ManageRecords
{
    protected static string $resource = TokenPriceResource::class;

    protected ?string $subheading = 'What companies pay for tokens. Set one price per token, add packs with a better price, or both. VAT follows Settings, Payments. Orders already placed keep their price.';

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()->label('Add a price')->modalHeading('Add a token price')->createAnother(false)->mutateDataUsing(function (array $data) {
                $slug = $base = Str::slug($data['name']) ?: 'tokens';
                for ($i = 2; Product::where('slug', $slug)->exists(); $i++) {
                    $slug = $base.'-'.$i;
                }

                return ['type' => 'tokens', 'slug' => $slug] + $data;
            }),
        ];
    }
}
