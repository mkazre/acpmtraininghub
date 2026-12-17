<?php

namespace App\Filament\Resources\GlueUpMembers;

use App\Filament\Concerns\AdminOnly;
use App\Filament\Resources\GlueUpMembers\Pages\ManageGlueUpMembers;
use App\Filament\Support\PersonFields;
use App\Models\Campaign;
use App\Models\GlueUpMember;
use App\Models\Lead;
use App\Notifications\LmsNotification;
use App\Services\KnownPerson;
use App\Services\Memberships;
use App\Support\IdNumber;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Actions\BulkAction;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Tabs;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Schemas\Components\Text;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Notification as Mailer;

/** ACPM's member register: from Glue Up, or leads that became members. */
class GlueUpMemberResource extends Resource
{
    use AdminOnly;

    protected static ?string $model = GlueUpMember::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedIdentification;

    protected static string|\UnitEnum|null $navigationGroup = 'Learners';

    protected static ?string $navigationLabel = 'ACPM members';

    protected static ?string $modelLabel = 'ACPM member';

    protected static ?string $slug = 'acpm-members';

    protected static ?int $navigationSort = 4;

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Tabs::make()->columnSpanFull()->tabs([
                Tab::make('Membership')->icon(Heroicon::OutlinedIdentification)->columns(2)->schema([
                    TextInput::make('membership_type')->label('Membership')->required()->maxLength(120)->datalist(fn () => self::types()),
                    TextInput::make('member_no')->label('Membership number')->maxLength(60),
                    DatePicker::make('member_since')->label('Member since')->native(false)->displayFormat('j F Y')->default(now()),
                    DatePicker::make('expires_at')->label('Valid until')->native(false)->displayFormat('j F Y')->default(fn () => GlueUpMember::nextExpiry())
                        ->helperText('Empty means no end date. What happens after this day is set under "Renewal rules".'),
                    TextInput::make('payment_reference')->label('Payment reference')->maxLength(120),
                    TextInput::make('nationality')->maxLength(60),
                    Text::make(fn (?GlueUpMember $record) => $record ? self::statusLine($record) : '')->columnSpanFull()->hiddenOn('create'),
                ]),
                ...PersonFields::tabs(),
                PersonFields::marketing(),
            ]),
        ]);
    }

    private static function statusLine(GlueUpMember $r): string
    {
        $status = GlueUpMember::STATUSES[$r->status] ?? $r->status;
        $why = match (true) {
            $r->ended => 'The membership was marked as ended. Use "Renew" to start it again.',
            (bool) $r->left_at => 'Glue Up has not listed this person since '.$r->left_at->format('j F Y').'.',
            $r->status === 'active' && $r->expires_at?->isPast() && ! $r->expires_at->isToday() => 'The date has passed, but Glue Up still lists this person as a member.',
            default => '',
        };

        return trim('Status: '.$status.'. '.$why);
    }

    /** Membership types in use, as suggestions. */
    public static function types(): array
    {
        return GlueUpMember::whereNotNull('membership_type')->where('membership_type', 'not like', 'Through company%')->distinct()->orderBy('membership_type')->pluck('membership_type')->all();
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('last_name')
            ->columns([
                TextColumn::make('last_name')->label('Name')->state(fn (GlueUpMember $r) => $r->name ?: '—')->description(fn (GlueUpMember $r) => $r->email)
                    ->searchable(['first_name', 'last_name', 'email', 'phone'])->sortable(),
                TextColumn::make('membership_type')->label('Membership')->placeholder('—')->description(fn (GlueUpMember $r) => $r->member_no)->searchable(['membership_type', 'member_no'])->limit(26)->tooltip(fn (GlueUpMember $r) => $r->membership_type),
                TextColumn::make('status')->badge()->formatStateUsing(fn ($state) => GlueUpMember::STATUSES[$state] ?? $state)
                    ->color(fn ($state) => ['active' => 'success', 'due' => 'warning'][$state] ?? 'gray'),
                TextColumn::make('expires_at')->label('Valid until')->date('j M Y')->placeholder('—')->sortable(),
                TextColumn::make('company')->searchable()->placeholder('—')->limit(18)->tooltip(fn (GlueUpMember $r) => $r->company)->toggleable(),
                TextColumn::make('province')->placeholder('—')->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('phone')->placeholder('—')->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('member_since')->label('Since')->date('j M Y')->placeholder('—')->sortable()->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('source')->toggleable(isToggledHiddenByDefault: true),
                IconColumn::make('user_id')->label('Account')->state(fn (GlueUpMember $r) => (bool) $r->user_id)->boolean(),
            ])
            ->filters([
                SelectFilter::make('membership_type')->label('Membership')->multiple()->options(fn () => GlueUpMember::whereNotNull('membership_type')->distinct()->orderBy('membership_type')->pluck('membership_type', 'membership_type')),
                SelectFilter::make('province')->multiple()->options(fn () => GlueUpMember::whereNotNull('province')->distinct()->orderBy('province')->pluck('province', 'province')),
                SelectFilter::make('list')->label('Glue Up list')->options(fn () => GlueUpMember::listNames()->mapWithKeys(fn ($l) => [$l => $l]))
                    ->query(fn ($query, array $data) => filled($data['value']) ? $query->whereJsonContains('lists', $data['value']) : $query),
                Filter::make('expiring')->label('Valid for 60 days or less')->query(fn ($query) => $query->where('status', 'active')->whereBetween('expires_at', [today(), today()->addDays(60)])),
                TernaryFilter::make('user_id')->label('Has an account')->nullable(),
                SelectFilter::make('consent')->label('Marketing')->options(Lead::CONSENT),
            ])
            ->recordActions([
                EditAction::make()->slideOver()->after(fn (GlueUpMember $record) => app(Memberships::class)->changed($record)),
                ActionGroup::make([
                    self::renewAction(),
                    self::idAction(),
                    Action::make('seal')->label('PrivySeal certificate')->icon(Heroicon::OutlinedCheckBadge)->url(fn (GlueUpMember $r) => $r->certificate_url ?: $r->seal_url, true)->visible(fn (GlueUpMember $r) => $r->certificate_url || $r->seal_url),
                    Action::make('end')->label('Mark as lapsed')->icon(Heroicon::OutlinedNoSymbol)->color('danger')->requiresConfirmation()->visible(fn (GlueUpMember $r) => $r->status !== 'lapsed')
                        ->modalDescription('Member prices stop now. If Glue Up still lists this person as a member, please end the membership there too, otherwise the next update makes them active again.')
                        ->action(fn (GlueUpMember $r, Memberships $svc) => $svc->end($r)),
                    Action::make('revert')->label('Move back to leads')->icon(Heroicon::OutlinedArrowUturnLeft)->requiresConfirmation()
                        ->visible(fn (GlueUpMember $r) => ! $r->member_id && Lead::where('member_id', $r->id)->exists())
                        ->modalDescription('For a lead that was made a member by mistake. Membership details entered here are lost.')
                        ->action(fn (GlueUpMember $r, Memberships $svc) => $svc->revert($r) ? Notification::make()->title('Back on the list of leads')->success()->send()
                            : Notification::make()->title('Glue Up lists this person as a member')->warning()->send()),
                    DeleteAction::make()->modalDescription('Removes the person from the member register. If they are still in Glue Up they will come back with the next update or import. "Mark as lapsed" is usually better.'),
                ]),
            ])
            ->toolbarActions([
                BulkAction::make('invite')->label('Invite to the Training Hub')->icon(Heroicon::OutlinedEnvelope)->requiresConfirmation()
                    ->modalDescription('Emails the selected people a link to set a password. People who already have an account, or whose membership has lapsed, are skipped. Hosting companies limit emails per hour, so please invite up to 50 people at a time.')
                    ->action(function (Collection $records, KnownPerson $known) {
                        $todo = $records->where('is_active', true)->whereNull('user_id')->whereNotNull('email')->unique('email');
                        $todo->take(50)->each(fn (GlueUpMember $m) => self::invite($m, $known));
                        Notification::make()->title(min(50, $todo->count()).' invited')->body($todo->count() > 50 ? ($todo->count() - 50).' are left. Please invite them in an hour.' : null)->success()->send();
                    })->deselectRecordsAfterCompletion(),
                BulkActionGroup::make([
                    BulkAction::make('renewAll')->label('Renew')->icon(Heroicon::OutlinedArrowPath)->schema(self::renewFields())
                        ->modalDescription('For people who have paid. Their membership becomes active until the new date.')
                        ->action(function (Collection $records, array $data, Memberships $svc) {
                            $records->each(fn (GlueUpMember $r) => $svc->renew($r, Carbon::parse($data['until']), $data['reference'] ?? null));
                            Notification::make()->title($records->count().' renewed')->success()->send();
                        })->deselectRecordsAfterCompletion(),
                    self::askAction(),
                    self::exportAction(),
                ]),
            ])
            ->emptyStateHeading('No members here')->emptyStateDescription('Import the Excel files from Glue Up with the button above, or connect Glue Up under System.');
    }

    private static function renewFields(): array
    {
        return [
            DatePicker::make('until')->label('Valid until')->native(false)->displayFormat('j F Y')->required()->after('today')->default(fn () => GlueUpMember::nextExpiry()),
            TextInput::make('reference')->label('Payment reference')->maxLength(120),
        ];
    }

    private static function renewAction(): Action
    {
        return Action::make('renew')->label('Renew')->icon(Heroicon::OutlinedArrowPath)->schema(self::renewFields())
            ->modalDescription(fn (GlueUpMember $r) => 'For when '.$r->name.' has paid. The membership becomes active until the new date.')
            ->action(function (GlueUpMember $r, array $data, Memberships $svc) {
                $svc->renew($r, Carbon::parse($data['until']), $data['reference'] ?? null);
                Notification::make()->title('Renewed until '.$r->expires_at->format('j F Y'))->success()->send();
            });
    }

    /** Opening the window is recorded in the activity log, without the number. */
    private static function idAction(): Action
    {
        return Action::make('idNumber')->label('ID number')->icon(Heroicon::OutlinedLockClosed)->modalWidth('md')
            ->modalDescription('Stored encrypted. Only admins and the person themselves can see it. Each time an admin opens this window is recorded in the activity log.')
            ->fillForm(function (GlueUpMember $r) {
                IdNumber::log($r);

                return ['id_number' => IdNumber::read($r)];
            })
            ->schema([TextInput::make('id_number')->label('ID or passport number')->maxLength(30)->autocomplete(false)])
            ->action(function (GlueUpMember $r, array $data) {
                $new = IdNumber::clean($data['id_number']);
                if ($new !== IdNumber::read($r)) {
                    $r->update(['id_number' => $new]);
                    IdNumber::log($r, $new ? 'ID number changed' : 'ID number removed');
                    Notification::make()->title('Saved')->success()->send();
                }
            });
    }

    private static function askAction(): BulkAction
    {
        return BulkAction::make('ask')->label('Ask for marketing permission')->icon(Heroicon::OutlinedEnvelope)->requiresConfirmation()
            ->modalDescription('Emails each selected person once, asking whether ACPM may send them marketing. People who already answered or were already asked are skipped.')
            ->action(function (Collection $records) {
                if (! Campaign::canSend()) {
                    Notification::make()->title('Not sent: the scheduled task is not running')->body(Campaign::CRON_HELP)->danger()->persistent()->send();

                    return;
                }
                $ids = $records->where('consent', 'unknown')->whereNull('consent_requested_at')->whereNotNull('email')->pluck('id');
                GlueUpMember::whereIn('id', $ids)->update(['ask_queued' => true]);
                Notification::make()->title($ids->count().' people will be asked')->body('The emails go out in small batches.')->success()->send();
            })->deselectRecordsAfterCompletion();
    }

    private static function exportAction(): BulkAction
    {
        return BulkAction::make('export')->label('Export CSV')->icon(Heroicon::OutlinedArrowDownTray)
            ->schema([\Filament\Forms\Components\Toggle::make('ids')->label('Include ID numbers')->helperText('Only if you need them: the file is not protected. This is recorded in the activity log.')])
            ->action(function (Collection $records, array $data) {
                $ids = (bool) ($data['ids'] ?? false);
                $ids && activity()->causedBy(auth()->user())->log('Exported '.$records->count().' members with ID numbers');

                return PersonFields::csv('acpm-members-'.now()->format('Y-m-d').'.csv',
                    ['First name', 'Last name', 'Email', 'Phone', 'Membership', 'Number', 'Status', 'Since', 'Valid until', 'Company', 'Job title', 'Province', 'City', 'Has account', 'Marketing', ...($ids ? ['ID number'] : [])],
                    $records->map(fn (GlueUpMember $m) => [$m->first_name, $m->last_name, $m->email, $m->phone, $m->membership_type, $m->member_no, GlueUpMember::STATUSES[$m->status] ?? $m->status, $m->member_since?->toDateString(), $m->expires_at?->toDateString(), $m->company, $m->position, $m->province, $m->city, $m->user_id ? 'Yes' : 'No', Lead::CONSENT[$m->consent] ?? $m->consent, ...($ids ? [IdNumber::read($m)] : [])]));
            });
    }

    public static function invite(GlueUpMember $member, KnownPerson $known): void
    {
        Mailer::route('mail', $member->email)->notify(new LmsNotification('account_link', [
            'subject' => 'Your ACPM Training Hub account is ready',
            'heading' => 'Hello'.($member->first_name ? ' '.$member->first_name : ''),
            'lines' => ['As an ACPM member you can use the ACPM Training Hub for your CPD, with member prices where they apply.', 'Use the button to check your details and choose a password. The link works for 14 days.'],
            'action' => ['Set up my account', $known->claimUrl($member->email, 14 * 24 * 60)],
        ]));
    }

    public static function getPages(): array
    {
        return ['index' => ManageGlueUpMembers::route('/')];
    }
}
