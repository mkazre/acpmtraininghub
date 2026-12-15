<?php

namespace App\Filament\Resources\Leads;

use App\Filament\Concerns\AdminOnly;
use App\Filament\Resources\Leads\Pages\ManageLeads;
use App\Models\Campaign;
use App\Models\Lead;
use BackedEnum;
use Filament\Actions\BulkAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Collection;

class LeadResource extends Resource
{
    use AdminOnly;

    protected static ?string $model = Lead::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedMegaphone;

    protected static string|\UnitEnum|null $navigationGroup = 'Marketing';

    protected static ?int $navigationSort = 1;

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(2)->components([
            TextInput::make('email')->email()->required()->unique(ignoreRecord: true)->columnSpanFull(),
            TextInput::make('first_name'), TextInput::make('last_name'), TextInput::make('phone')->tel(), TextInput::make('company'),
            Select::make('consent')->label('Agreed to marketing?')->options(Lead::CONSENT)->default('unknown')->required()->selectablePlaceholder(false),
            TextInput::make('consent_source')->label('How did they agree?')->requiredIf('consent', 'yes')->helperText('POPIA: ACPM must be able to show this.'),
            Textarea::make('notes')->rows(2)->columnSpanFull(),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('created_at', 'desc')
            ->columns([
                TextColumn::make('email')->label('Person')->state(fn (Lead $r) => $r->name)->description(fn (Lead $r) => $r->email)->searchable(['email', 'first_name', 'last_name']),
                TextColumn::make('company')->searchable()->placeholder('—'),
                TextColumn::make('phone')->placeholder('—')->toggleable(),
                TextColumn::make('consent')->badge()->formatStateUsing(fn ($state) => Lead::CONSENT[$state] ?? $state)
                    ->color(fn ($state) => ['yes' => 'success', 'no' => 'danger'][$state] ?? 'gray')
                    ->description(fn (Lead $r) => $r->consent === 'unknown' && $r->consent_requested_at ? 'Asked '.$r->consent_requested_at->format('j M Y') : ($r->ask_queued ? 'Will be asked soon' : $r->consent_source)),
                IconColumn::make('user_id')->label('Signed up')->state(fn (Lead $r) => (bool) $r->user_id)->boolean(),
                TextColumn::make('source')->placeholder('—')->toggleable(),
                TextColumn::make('created_at')->label('Added')->date('j M Y')->sortable(),
            ])
            ->filters([SelectFilter::make('consent')->options(Lead::CONSENT)])
            ->recordActions([EditAction::make()])
            ->toolbarActions([
                BulkAction::make('ask')->label('Ask for permission')->icon(Heroicon::OutlinedEnvelope)->requiresConfirmation()
                    ->modalDescription('Emails each selected person once, asking whether ACPM may send them marketing. People who already answered or were already asked are skipped.')
                    ->action(function (Collection $records) {
                        if (! Campaign::canSend()) {
                            Notification::make()->title('Not sent: the scheduled task is not running')->body(Campaign::CRON_HELP)->danger()->persistent()->send();

                            return;
                        }
                        $n = 0;
                        foreach ($records->where('consent', 'unknown')->whereNull('consent_requested_at')->pluck('id')->chunk(500) as $ids) {
                            $n += Lead::whereIn('id', $ids)->update(['ask_queued' => true]);
                        }
                        Notification::make()->title($n.' people will be asked')->body('The emails go out in small batches.')->success()->send();
                    })->deselectRecordsAfterCompletion(),
                DeleteBulkAction::make(),
            ]);
    }

    public static function getPages(): array
    {
        return ['index' => ManageLeads::route('/')];
    }
}
