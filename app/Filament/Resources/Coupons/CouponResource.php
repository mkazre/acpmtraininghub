<?php

namespace App\Filament\Resources\Coupons;

use App\Filament\Resources\Coupons\Pages\ManageCoupons;
use App\Filament\Support\Fields;
use App\Models\Coupon;
use App\Models\Product;
use BackedEnum;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\ToggleColumn;
use Filament\Tables\Table;
use Illuminate\Support\Str;

class CouponResource extends Resource
{
    protected static ?string $model = Coupon::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedTicket;

    protected static string|\UnitEnum|null $navigationGroup = 'Commerce';

    protected static ?int $navigationSort = 3;

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(2)->components([
            TextInput::make('code')->required()->unique(ignoreRecord: true)->dehydrateStateUsing(fn ($state) => strtoupper(trim($state)))
                ->suffixAction(\Filament\Actions\Action::make('gen')->icon(Heroicon::OutlinedSparkles)->action(fn (Set $set) => $set('code', 'ACPM-'.strtoupper(Str::random(6))))),
            TextInput::make('description'),
            Select::make('type')->options(['percent' => 'Percentage off', 'fixed' => 'Fixed amount off'])->default('percent')->required()->live(),
            TextInput::make('value')->numeric()->required()
                ->prefix(fn (Get $get) => $get('type') === 'fixed' ? 'R' : null)->suffix(fn (Get $get) => $get('type') === 'percent' ? '%' : null)
                ->helperText(fn (Get $get) => $get('type') === 'fixed' ? 'Amount in Rand' : null),
            Fields::money('min_subtotal_cents', 'Minimum spend'),
            TextInput::make('max_uses')->numeric()->helperText('Blank = unlimited'),
            TextInput::make('max_uses_per_user')->numeric(),
            Select::make('product_ids')->label('Limit to products')->multiple()->options(fn () => Product::pluck('name', 'id'))->helperText('Blank = whole cart'),
            DateTimePicker::make('starts_at')->native(false),
            DateTimePicker::make('expires_at')->native(false),
            Fields::active(),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table->columns([
            TextColumn::make('code')->searchable()->copyable()->fontFamily('mono')->weight('bold'),
            TextColumn::make('value')->formatStateUsing(fn ($state, Coupon $r) => $r->type === 'percent' ? rtrim(rtrim($state, '0'), '.').'%' : 'R '.$state),
            TextColumn::make('used_count')->label('Used')->formatStateUsing(fn ($state, Coupon $r) => $state.($r->max_uses ? ' / '.$r->max_uses : '')),
            TextColumn::make('expires_at')->date('j M Y')->placeholder('Never'),
            ToggleColumn::make('is_active')->label('Active'),
        ])->recordActions([EditAction::make(), DeleteAction::make()]);
    }

    public static function getPages(): array
    {
        return ['index' => ManageCoupons::route('/')];
    }
}
