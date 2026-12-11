<?php

namespace App\Filament\Resources\Webhooks;

use App\Filament\Resources\Webhooks\Pages\ManageWebhooks;
use App\Filament\Support\Fields;
use App\Models\Webhook;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\ToggleColumn;
use Filament\Tables\Table;
use Illuminate\Support\Str;

class WebhookResource extends Resource
{
    protected static ?string $model = Webhook::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedBolt;

    protected static string|\UnitEnum|null $navigationGroup = 'System';

    protected static ?string $navigationLabel = 'Webhooks & Zapier';

    protected static ?int $navigationSort = 3;

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            TextInput::make('name')->required(),
            TextInput::make('url')->url()->required()->helperText('Works with Zapier, Make, Power Automate or your CRM.'),
            TextInput::make('secret')->default(fn () => Str::random(40))->helperText('Payloads are signed with HMAC-SHA256 in the X-ACPM-Signature header.'),
            CheckboxList::make('events')->options(Webhook::EVENTS)->columns(2)->required(),
            Fields::active(),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table->columns([
            TextColumn::make('name')->weight('semibold')->description(fn ($record) => $record->url),
            TextColumn::make('events')->badge()->color('gray'),
            TextColumn::make('last_status')->label('Last response')->badge()->color(fn ($state) => $state >= 200 && $state < 300 ? 'success' : 'danger')->placeholder('—'),
            ToggleColumn::make('is_active')->label('Active'),
        ])->recordActions([
            Action::make('test')->icon(Heroicon::OutlinedPaperAirplane)->action(function (Webhook $r) {
                $body = json_encode(['event' => 'test', 'data' => ['message' => 'Hello from the ACPM Training Hub'], 'sent_at' => now()->toIso8601String()]);
                $res = rescue(fn () => \Illuminate\Support\Facades\Http::timeout(10)->withHeaders(['X-ACPM-Event' => 'test', 'X-ACPM-Signature' => hash_hmac('sha256', $body, (string) $r->secret)])->withBody($body, 'application/json')->post($r->url), null, false);
                $r->update(['last_status' => $res?->status(), 'last_sent_at' => now()]);
                Notification::make()->title($res?->successful() ? 'Delivered ('.$res->status().')' : 'Failed '.($res?->status() ?? 'connection error'))->{$res?->successful() ? 'success' : 'danger'}()->send();
            }),
            EditAction::make(), DeleteAction::make(),
        ]);
    }

    public static function getPages(): array
    {
        return ['index' => ManageWebhooks::route('/')];
    }
}
