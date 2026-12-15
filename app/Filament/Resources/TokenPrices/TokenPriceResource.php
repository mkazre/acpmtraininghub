<?php

namespace App\Filament\Resources\TokenPrices;

use App\Filament\Concerns\AdminOnly;
use App\Filament\Resources\TokenPrices\Pages\ManageTokenPrices;
use App\Filament\Support\AccessForm;
use App\Filament\Support\Fields;
use App\Models\Product;
use App\Support\Money;
use BackedEnum;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\ToggleColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

/** Token packs are products of type "tokens"; this screen only shows what matters for them. */
class TokenPriceResource extends Resource
{
    use AdminOnly;

    protected static ?string $model = Product::class;

    protected static ?string $slug = 'token-prices';

    protected static ?string $modelLabel = 'token price';

    protected static ?string $navigationLabel = 'Token prices';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedTicket;

    protected static string|\UnitEnum|null $navigationGroup = 'Commerce';

    protected static ?int $navigationSort = 3;

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->where('type', 'tokens');
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(2)->components([
            TextInput::make('name')->required()->maxLength(150)->placeholder('For example: Single token, or 10 tokens')->columnSpanFull(),
            TextInput::make('token_rules.tokens')->label('How many tokens?')->numeric()->integer()->minValue(1)->maxValue(10000)->default(1)->required()
                ->helperText('Use 1 to set a price per token. Buyers choose how many they want.'),
            Fields::money('price_cents', 'Price')->required()->minValue(1)->helperText('For all the tokens together.'),
            Fields::money('member_price_cents', 'Price for ACPM members')->minValue(1)->helperText('Optional. Used when the buyer is an active member.'),
            Fields::money('sale_price_cents', 'Sale price')->minValue(1)->helperText('Optional.'),
            DateTimePicker::make('sale_ends_at')->label('Sale ends')->native(false),
            TextInput::make('token_rules.valid_months')->label('Valid for how many months?')->numeric()->integer()->minValue(1)->maxValue(120)->helperText('Empty = no end date.'),
            Radio::make('token_rules.scope')->label('What can these tokens be used for?')->options(['all' => 'Any programme', 'category' => 'Programmes in certain categories', 'courses' => 'Programmes from a list'])
                ->default('all')->required()->live()->columnSpanFull(),
            ...AccessForm::programmes(fn (Get $get) => (string) $get('token_rules.scope'), 'token_rules.'),
            Textarea::make('description')->label('Short description (optional)')->rows(2)->maxLength(300)->columnSpanFull(),
            Fields::active(),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('price_cents')
            ->columns([
                TextColumn::make('name')->searchable()->weight('semibold')->wrap(),
                TextColumn::make('tokens')->state(fn (Product $r) => $r->token_rules['tokens'] ?? 1),
                Fields::moneyColumn('price_cents', 'Price'),
                TextColumn::make('each')->label('Per token')->state(fn (Product $r) => Money::format((int) round($r->price_cents / max(1, (int) ($r->token_rules['tokens'] ?? 1))))),
                Fields::moneyColumn('member_price_cents', 'Members'),
                Fields::moneyColumn('sale_price_cents', 'Sale'),
                ToggleColumn::make('is_active')->label('Available'),
            ])
            ->recordActions([EditAction::make()->modalHeading('Change token price')])
            ->emptyStateHeading('No token prices yet')
            ->emptyStateDescription('Until you add one, companies see “Ask for a price”.');
    }

    public static function getPages(): array
    {
        return ['index' => ManageTokenPrices::route('/')];
    }
}
