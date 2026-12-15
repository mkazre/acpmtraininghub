<?php

namespace App\Filament\Resources\Products;

use App\Filament\Resources\Products\Pages\CreateProduct;
use App\Filament\Resources\Products\Pages\EditProduct;
use App\Filament\Resources\Products\Pages\ListProducts;
use App\Filament\Support\AccessForm;
use App\Filament\Support\Fields;
use App\Models\Product;
use BackedEnum;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Group;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\ToggleColumn;
use Filament\Tables\Table;

class ProductResource extends Resource
{
    protected static ?string $model = Product::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedShoppingBag;

    protected static string|\UnitEnum|null $navigationGroup = 'Commerce';

    protected static ?int $navigationSort = 2;

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(2)->components([
            Section::make('Product')->columns(2)->columnSpanFull()->schema([
                Fields::title('name', 'Name'),
                TextInput::make('slug')->required()->rule('alpha_dash'),
                Select::make('type')->options(Product::TYPES)->required()->default('course')->live(),
                Select::make('course_id')->label('Programme')->relationship('course', 'title')->searchable()->preload()
                    ->visible(fn (Get $get) => in_array($get('type'), ['course', 'seats'])),
                Select::make('courses')->label('Programmes in bundle')->relationship('courses', 'title')->multiple()->preload()->searchable()->columnSpanFull()
                    ->visible(fn (Get $get) => $get('type') === 'bundle'),
                Group::make([
                    TextInput::make('token_rules.tokens')->label('Tokens in this pack')->numeric()->integer()->minValue(1)->maxValue(10000)->required(),
                    TextInput::make('token_rules.valid_months')->label('Valid for how many months?')->numeric()->integer()->minValue(1)->maxValue(120)->helperText('Empty = no end date'),
                    Radio::make('token_rules.scope')->label('What can the tokens be used for?')->options(['all' => 'Any programme', 'category' => 'Programmes in certain categories', 'courses' => 'Programmes from a list'])->default('all')->required()->live()->columnSpanFull(),
                    ...AccessForm::programmes(fn (Get $get) => (string) $get('token_rules.scope'), 'token_rules.'),
                ])->columns(2)->columnSpanFull()->visible(fn (Get $get) => $get('type') === 'tokens'),
                Textarea::make('description')->rows(3)->columnSpanFull(),
                Fields::active(),
            ]),
            Section::make('Pricing (VAT inclusive)')->columns(3)->columnSpanFull()->schema([
                Fields::money('price_cents', 'Price')->required(),
                Fields::money('member_price_cents', 'Member price'),
                Fields::money('sale_price_cents', 'Sale price'),
                DateTimePicker::make('sale_ends_at')->label('Sale ends')->native(false),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table->columns([
            TextColumn::make('name')->searchable()->weight('semibold')->wrap(),
            TextColumn::make('type')->badge()->formatStateUsing(fn ($state) => Product::TYPES[$state] ?? $state)->color('gray'),
            Fields::moneyColumn('price_cents', 'Price'),
            Fields::moneyColumn('member_price_cents', 'Member'),
            Fields::moneyColumn('sale_price_cents', 'Sale'),
            ToggleColumn::make('is_active')->label('Active'),
        ])->recordActions([EditAction::make()]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListProducts::route('/'),
            'create' => CreateProduct::route('/create'),
            'edit' => EditProduct::route('/{record}/edit'),
        ];
    }
}
