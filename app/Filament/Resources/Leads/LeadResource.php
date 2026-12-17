<?php

namespace App\Filament\Resources\Leads;

use App\Filament\Concerns\AdminOnly;
use App\Filament\Resources\GlueUpMembers\GlueUpMemberResource;
use App\Filament\Resources\Leads\Pages\ManageLeads;
use App\Filament\Support\PersonFields;
use App\Models\Campaign;
use App\Models\GlueUpMember;
use App\Models\Lead;
use App\Services\KnownPerson;
use App\Services\Memberships;
use App\Support\AlertHooks;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Actions\BulkAction;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Checkbox;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Tabs;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\SelectColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Str;

/** People ACPM knows who are not members. Members live in the member register, see GlueUpMemberResource. */
class LeadResource extends Resource
{
    use AdminOnly;

    protected static ?string $model = Lead::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedMegaphone;

    protected static string|\UnitEnum|null $navigationGroup = 'Marketing';

    protected static ?int $navigationSort = 1;

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Tabs::make()->columnSpanFull()->tabs([
                Tab::make('Progress')->icon(Heroicon::OutlinedArrowTrendingUp)->columns(2)->schema([
                    Select::make('stage')->options(Lead::STAGES)->default('new')->required()->selectablePlaceholder(false),
                    TextInput::make('interest')->label('Membership they are interested in')->maxLength(120)->datalist(fn () => GlueUpMemberResource::types()),
                ]),
                ...PersonFields::tabs(),
                PersonFields::marketing(),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort(fn ($query) => $query->orderByRaw('coalesce(glueup_created_at, created_at) desc'))
            ->columns([
                TextColumn::make('email')->label('Person')->state(fn (Lead $r) => $r->name)->description(fn (Lead $r) => $r->email)->searchable(['email', 'first_name', 'last_name', 'phone']),
                TextColumn::make('company')->searchable()->placeholder('—')->limit(20)->tooltip(fn (Lead $r) => implode(', ', array_filter([$r->position, $r->company])) ?: null),
                TextColumn::make('interest')->label('Interested in')->placeholder('—')->wrap()->toggleable(isToggledHiddenByDefault: true),
                SelectColumn::make('stage')->options(Lead::STAGES)->selectablePlaceholder(false)->visible(fn ($livewire) => ($livewire->activeTab ?? null) !== 'converted'),
                TextColumn::make('converted_at')->label('Became a member')->date('j M Y')->sortable()->description(fn (Lead $r) => $r->converted_by ? 'By '.$r->converted_by : null)->visible(fn ($livewire) => ($livewire->activeTab ?? null) === 'converted'),
                TextColumn::make('consent')->label('Marketing')->badge()->wrap()->formatStateUsing(fn ($state) => Lead::CONSENT[$state] ?? $state)
                    ->color(fn ($state) => ['yes' => 'success', 'no' => 'danger'][$state] ?? 'gray')
                    ->description(fn (Lead $r) => $r->consent === 'unknown' && $r->consent_requested_at ? 'Asked '.$r->consent_requested_at->format('j M Y') : ($r->ask_queued ? 'Will be asked soon' : Str::limit((string) $r->consent_source, 30))),
                TextColumn::make('events_registered')->label('Events')->alignCenter()->sortable()->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('position')->label('Job title')->placeholder('—')->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('phone')->placeholder('—')->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('province')->placeholder('—')->toggleable(isToggledHiddenByDefault: true),
                IconColumn::make('user_id')->label('Has account')->state(fn (Lead $r) => (bool) $r->user_id)->boolean()->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('source')->placeholder('—')->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('created_at')->label('Added')->date('j M Y')->sortable()->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                SelectFilter::make('consent')->label('Marketing')->options(Lead::CONSENT),
                SelectFilter::make('stage')->multiple()->options(Lead::STAGES),
                SelectFilter::make('interest')->label('Interested in')->multiple()->options(fn () => Lead::whereNotNull('interest')->distinct()->orderBy('interest')->pluck('interest', 'interest')),
                SelectFilter::make('list')->label('Glue Up list')->options(fn () => Lead::listNames()->mapWithKeys(fn ($l) => [$l => $l]))
                    ->query(fn ($query, array $data) => filled($data['value']) ? $query->whereJsonContains('lists', $data['value']) : $query),
                SelectFilter::make('province')->multiple()->options(fn () => Lead::whereNotNull('province')->distinct()->orderBy('province')->pluck('province', 'province')),
                SelectFilter::make('owner')->label('Handled by')->options(fn () => Lead::whereNotNull('owner')->distinct()->orderBy('owner')->pluck('owner', 'owner')),
                Filter::make('events')->label('Came to two or more events')->query(fn ($query) => $query->where('events_registered', '>=', 2)),
                TernaryFilter::make('user_id')->label('Has an account')->nullable(),
            ])
            ->recordActions([
                self::convertAction(),
                ActionGroup::make([EditAction::make()->slideOver(), DeleteAction::make()]),
            ])
            ->toolbarActions([
                BulkAction::make('convertAll')->label('Make members')->icon(Heroicon::OutlinedIdentification)->schema(self::convertFields(many: true))
                    ->modalDescription('For people who have all paid for the same membership.')
                    ->action(function (Collection $records, array $data) {
                        $done = $records->whereNull('converted_at')->each(fn (Lead $r) => self::convert($r, $data));
                        Notification::make()->title($done->count().' leads are members now')->success()->send();
                    })->deselectRecordsAfterCompletion(),
                BulkActionGroup::make([
                    BulkAction::make('ask')->label('Ask for marketing permission')->icon(Heroicon::OutlinedEnvelope)->requiresConfirmation()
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
                    BulkAction::make('stage')->label('Change stage')->icon(Heroicon::OutlinedArrowTrendingUp)
                        ->schema([Select::make('stage')->options(Lead::STAGES)->required()])
                        ->action(fn (Collection $records, array $data) => $records->each(fn (Lead $r) => $r->update(['stage' => $data['stage']])))->deselectRecordsAfterCompletion(),
                    BulkAction::make('export')->label('Export CSV')->icon(Heroicon::OutlinedArrowDownTray)
                        ->action(fn (Collection $records) => PersonFields::csv('leads-'.now()->format('Y-m-d').'.csv',
                            ['First name', 'Last name', 'Email', 'Phone', 'Company', 'Job title', 'Interested in', 'Stage', 'Marketing', 'Events', 'Province', 'City', 'Glue Up lists', 'Source'],
                            $records->map(fn (Lead $l) => [$l->first_name, $l->last_name, $l->email, $l->phone, $l->company, $l->position, $l->interest, Lead::STAGES[$l->stage] ?? $l->stage, Lead::CONSENT[$l->consent] ?? $l->consent, $l->events_registered, $l->province, $l->city, implode('; ', (array) $l->lists), $l->source]))),
                    DeleteBulkAction::make(),
                ]),
            ])
            ->emptyStateHeading('No leads here');
    }

    private static function convertFields(bool $many = false): array
    {
        return [
            Checkbox::make('paid')->label($many ? 'These people have paid for their membership' : 'This person has paid for their membership')->accepted()->validationMessages(['accepted' => 'Only paid memberships make someone a member.']),
            TextInput::make('membership_type')->label('Membership')->required()->maxLength(120)->datalist(fn () => GlueUpMemberResource::types()),
            ...($many ? [] : [TextInput::make('member_no')->label('Membership number')->maxLength(60), TextInput::make('payment_reference')->label('Payment reference')->maxLength(120)]),
            DatePicker::make('member_since')->label('Member since')->native(false)->displayFormat('j F Y')->default(now())->required(),
            DatePicker::make('expires_at')->label('Valid until')->native(false)->displayFormat('j F Y')->required()->after('today')->default(fn () => GlueUpMember::nextExpiry()),
            Toggle::make('invite')->label('Email an invitation to the Training Hub')->default(true)->helperText('With a link to choose a password. Skipped for people who already have an account.'),
        ];
    }

    private static function convertAction(): Action
    {
        return Action::make('convert')->label('Make member')->icon(Heroicon::OutlinedIdentification)
            ->visible(fn (Lead $r) => ! $r->converted_at)
            ->modalHeading(fn (Lead $r) => 'Make '.$r->name.' a member')->modalSubmitActionLabel('Make member')
            ->modalDescription('They move from the leads to ACPM members, with their details and history, and get member prices once they have an account.')
            ->fillForm(fn (Lead $r) => ['membership_type' => $r->interest, 'member_since' => now(), 'expires_at' => GlueUpMember::nextExpiry(), 'invite' => ! $r->user_id])
            ->schema(self::convertFields())
            ->action(function (Lead $r, array $data) {
                self::convert($r, $data);
                Notification::make()->title($r->name.' is a member now')->success()
                    ->actions([Action::make('open')->label('Open ACPM members')->url(url('/admin/acpm-members?search='.urlencode($r->email)))])->send();
            });
    }

    private static function convert(Lead $lead, array $data): void
    {
        $member = app(Memberships::class)->convert($lead, [
            'membership_type' => $data['membership_type'], 'member_no' => $data['member_no'] ?? null, 'payment_reference' => $data['payment_reference'] ?? null,
            'member_since' => $data['member_since'], 'expires_at' => $data['expires_at'],
        ], auth()->user()->name);
        AlertHooks::raise('lead_converted', $member->name.' is now an ACPM member', [$member->summary.'.', 'Converted by '.auth()->user()->name.'.'], url('/admin/acpm-members'));
        if (($data['invite'] ?? false) && ! $member->user_id && $member->email) {
            rescue(fn () => GlueUpMemberResource::invite($member, app(KnownPerson::class)));
        }
    }

    public static function getPages(): array
    {
        return ['index' => ManageLeads::route('/')];
    }
}
