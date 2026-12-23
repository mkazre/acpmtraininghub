<?php

namespace App\Filament\Resources\Orders;

use App\Filament\Concerns\UsesIdInRecordUrls;
use App\Filament\Resources\Orders\Pages\ListOrders;
use App\Filament\Resources\Orders\Pages\ViewOrder;
use App\Filament\Support\Fields;
use App\Models\Order;
use App\Services\Commerce\OrderService;
use App\Support\Money;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Infolists\Components\RepeatableEntry;
use Filament\Infolists\Components\TextEntry;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Support\Facades\Storage;

class OrderResource extends Resource
{
    use UsesIdInRecordUrls;

    protected static ?string $model = Order::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedReceiptPercent;

    protected static string|\UnitEnum|null $navigationGroup = 'Commerce';

    protected static ?int $navigationSort = 1;

    protected static ?string $recordTitleAttribute = 'number';

    public static function getNavigationBadge(): ?string
    {
        return Order::where('status', 'pending')->where('gateway', 'eft')->count() ?: null;
    }

    public static function getNavigationBadgeTooltip(): ?string
    {
        return 'EFT orders awaiting payment confirmation';
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function statusColor(?string $s): string
    {
        return match ($s) {
            'paid' => 'success', 'pending' => 'warning', 'failed', 'cancelled' => 'danger', default => 'gray'
        };
    }

    public static function infolist(Schema $schema): Schema
    {
        return $schema->columns(3)->components([
            Section::make('Items')->columnSpan(2)->schema([
                RepeatableEntry::make('items')->hiddenLabel()->columns(4)->schema([
                    TextEntry::make('name')->hiddenLabel()->weight('semibold')->columnSpan(2)
                        ->helperText(fn ($record) => $record->gift_recipient_email ? 'Gift for '.$record->gift_recipient_name.' <'.$record->gift_recipient_email.'>'.($record->gift_redeemed_at ? ' · redeemed' : ' · not yet redeemed') : null),
                    TextEntry::make('quantity')->hiddenLabel()->prefix('× '),
                    TextEntry::make('total_cents')->hiddenLabel()->formatStateUsing(fn ($state) => Money::format($state))->alignEnd(),
                ]),
                Grid::make(2)->schema([
                    TextEntry::make('subtotal_cents')->label('Subtotal')->formatStateUsing(fn ($state) => Money::format($state)),
                    TextEntry::make('discount_cents')->label('Discount')->formatStateUsing(fn ($state, $record) => $state ? '− '.Money::format($state).($record->coupon ? ' ('.$record->coupon->code.')' : '') : '—'),
                    TextEntry::make('vat_cents')->label(fn ($record) => $record?->vatLabel() ?? 'VAT')->formatStateUsing(fn ($state) => $state ? Money::format($state) : 'None'),
                    TextEntry::make('total_cents')->label('Total')->formatStateUsing(fn ($state) => Money::format($state))->weight('bold')->size('lg'),
                ]),
            ]),
            Grid::make(1)->columnSpan(1)->schema([
                Section::make('Order')->schema([
                    TextEntry::make('status')->badge()->formatStateUsing(fn ($state) => Order::STATUSES[$state] ?? $state)->color(fn ($state) => static::statusColor($state)),
                    TextEntry::make('created_at')->label('Placed')->dateTime('j M Y, H:i'),
                    TextEntry::make('paid_at')->dateTime('j M Y, H:i')->placeholder('—'),
                    TextEntry::make('gateway')->formatStateUsing(fn ($state) => strtoupper($state)),
                    TextEntry::make('gateway_ref')->label('Gateway reference')->placeholder('—')->copyable(),
                    TextEntry::make('invoice_number')->placeholder('Issued on payment'),
                ]),
                Section::make('Customer')->schema([
                    TextEntry::make('user.name')->label('Name'),
                    TextEntry::make('user.email')->label('Email')->copyable(),
                    TextEntry::make('billing.company')->label('Company')->placeholder('—'),
                    TextEntry::make('billing.vat_number')->label('VAT number')->placeholder('—'),
                ]),
            ]),
            Section::make('Payment log')->columnSpanFull()->collapsible()->collapsed()->schema([
                RepeatableEntry::make('events')->hiddenLabel()->columns(4)->schema([
                    TextEntry::make('created_at')->hiddenLabel()->dateTime('j M H:i:s'),
                    TextEntry::make('gateway')->hiddenLabel(),
                    TextEntry::make('event')->hiddenLabel(),
                    TextEntry::make('verified')->hiddenLabel()->formatStateUsing(fn ($state) => $state ? 'Verified' : 'Unverified')->badge()->color(fn ($state) => $state ? 'success' : 'danger'),
                ]),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('created_at', 'desc')
            ->modifyQueryUsing(fn ($query) => $query->with('user')->withCount('items'))
            ->columns([
                TextColumn::make('number')->searchable()->weight('semibold')->fontFamily('mono'),
                TextColumn::make('user.name')->label('Customer')->searchable()->description(fn ($record) => $record->user?->email),
                TextColumn::make('items_count')->label('Items')->alignCenter(),
                Fields::moneyColumn('total_cents', 'Total'),
                TextColumn::make('gateway')->formatStateUsing(fn ($state) => strtoupper($state))->color('gray'),
                TextColumn::make('status')->badge()->formatStateUsing(fn ($state) => Order::STATUSES[$state] ?? $state)->color(fn ($state) => static::statusColor($state)),
                TextColumn::make('created_at')->label('Date')->dateTime('j M Y H:i')->sortable(),
            ])
            ->filters([
                SelectFilter::make('status')->options(Order::STATUSES),
                SelectFilter::make('gateway')->options(['payfast' => 'PayFast', 'yoco' => 'Yoco', 'paystack' => 'Paystack', 'eft' => 'EFT', 'test' => 'Test']),
                Filter::make('this_month')->label('This month')->query(fn ($query) => $query->where('created_at', '>=', now()->startOfMonth())),
            ])
            ->recordActions([ViewAction::make(), static::markPaidAction()]);
    }

    public static function markPaidAction(): Action
    {
        return Action::make('markPaid')->label('Mark paid')->icon(Heroicon::OutlinedBanknotes)->color('success')
            ->visible(fn (Order $r) => $r->status === 'pending')
            ->schema([TextInput::make('reference')->label('Payment reference (e.g. EFT ref)')])
            ->action(function (Order $r, array $data, OrderService $svc) {
                $svc->markPaid($r, $data['reference'] ?? 'manual-'.auth()->id(), ['manual' => true, 'by' => auth()->user()->email]);
                Notification::make()->title('Order marked paid. Access granted and invoice emailed.')->success()->send();
            });
    }

    public static function refundAction(): Action
    {
        return Action::make('refund')->icon(Heroicon::OutlinedArrowUturnLeft)->color('danger')
            ->visible(fn (Order $r) => in_array($r->status, ['paid', 'partially_refunded']))
            ->fillForm(fn (Order $r) => ['amount' => number_format(($r->total_cents - $r->refunds()->sum('amount_cents')) / 100, 2, '.', '')])
            ->schema([
                TextInput::make('amount')->prefix('R')->numeric()->required(),
                Textarea::make('reason')->rows(2),
                Toggle::make('revoke')->label('Revoke programme access')->default(true),
            ])
            ->modalDescription('Records the refund here. Process the money back through the payment gateway dashboard.')
            ->action(function (Order $r, array $data, OrderService $svc) {
                $svc->refund($r, (int) round($data['amount'] * 100), $data['reason'] ?? null, (bool) $data['revoke'], auth()->user());
                Notification::make()->title('Refund recorded')->success()->send();
            });
    }

    public static function invoiceAction(): Action
    {
        return Action::make('invoice')->label('Invoice PDF')->icon(Heroicon::OutlinedDocumentText)->color('gray')
            ->visible(fn (Order $r) => $r->paid_at !== null)
            ->action(function (Order $r, OrderService $svc) {
                $path = ($r->invoice_path && Storage::disk('local')->exists($r->invoice_path)) ? $r->invoice_path : $svc->generateInvoice($r);

                return Storage::disk('local')->download($path, basename($path));
            });
    }

    public static function getPages(): array
    {
        return [
            'index' => ListOrders::route('/'),
            'view' => ViewOrder::route('/{record}'),
        ];
    }

    public static function getRecordRouteKeyName(): ?string
    {
        return 'id';
    }
}
