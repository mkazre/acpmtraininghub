<?php

namespace App\Filament\Resources\Users;

use App\Filament\Resources\Users\Pages\CreateUser;
use App\Filament\Resources\Users\Pages\EditUser;
use App\Filament\Resources\Users\Pages\ListUsers;
use App\Filament\Resources\Users\RelationManagers\AccessRelationManager;
use App\Filament\Resources\Users\RelationManagers\CertificatesRelationManager;
use App\Filament\Resources\Users\RelationManagers\CpdEntriesRelationManager;
use App\Filament\Resources\Users\RelationManagers\EnrolmentsRelationManager;
use App\Filament\Support\AccessForm;
use App\Filament\Support\Fields;
use App\Models\User;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Actions\BulkAction;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Tabs;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Schemas\Components\Text;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\ImageColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Spatie\Permission\Models\Role;

class UserResource extends Resource
{
    protected static ?string $model = User::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedUsers;

    protected static string|\UnitEnum|null $navigationGroup = 'Learners';

    protected static ?string $navigationLabel = 'People';

    protected static ?int $navigationSort = 1;

    protected static ?string $recordTitleAttribute = 'name';

    public static function getGloballySearchableAttributes(): array
    {
        return ['name', 'email', 'member_no', 'company'];
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Tabs::make()->columnSpanFull()->tabs([
                Tab::make('Profile')->icon(Heroicon::OutlinedUser)->columns(2)->schema([
                    TextInput::make('first_name')->required(),
                    TextInput::make('last_name')->required(),
                    TextInput::make('email')->email()->required()->unique(ignoreRecord: true),
                    TextInput::make('phone')->tel(),
                    TextInput::make('company'),
                    Fields::image('avatar', 'Profile photo', 'avatars')->avatar(),
                ]),
                Tab::make('Membership')->icon(Heroicon::OutlinedIdentification)->columns(2)->schema([
                    Toggle::make('is_member')->label('ACPM member (gets member pricing)')->columnSpanFull(),
                    Toggle::make('is_committee')->label('ACPM committee member')->columnSpanFull()
                        ->helperText('Lets them send forms limited to members where the form allows committee members, e.g. presenting a Mentorship Hour session.'),
                    TextInput::make('member_no')->label('Member number'),
                    TextInput::make('membership_grade')->label('Grade'),
                    Select::make('membership_status')->options(['active' => 'Active', 'due' => 'Due for renewal', 'lapsed' => 'Lapsed', 'pending' => 'Pending', 'suspended' => 'Suspended']),
                    Text::make(fn (?User $record) => $record?->memberRecord ? 'This person is in the member register, which decides the fields above: '.$record->memberRecord->summary.'. Change it under ACPM members.' : 'This person is not in the member register.')->columnSpanFull()->hiddenOn('create'),
                    TextInput::make('council')->label('Professional council'),
                    TextInput::make('council_reg_no')->label('Council registration no.'),
                    TextInput::make('cpd_target')->label('Annual CPD target')->numeric(),
                ]),
                Tab::make('Access & security')->icon(Heroicon::OutlinedShieldCheck)->columns(2)->schema([
                    Select::make('roles')->relationship('roles', 'name')->multiple()->preload()->default(fn () => [Role::where('name', 'learner')->value('id')])
                        ->getOptionLabelFromRecordUsing(fn ($record) => ucwords(str_replace('_', ' ', $record->name))),
                    TextInput::make('password')->password()->revealable()->minLength(8)
                        ->dehydrated(fn ($state) => filled($state))->dehydrateStateUsing(fn ($state) => Hash::make($state))
                        ->required(fn (string $operation) => $operation === 'create')->helperText('Leave blank to keep the current password.'),
                    DateTimePicker::make('email_verified_at')->label('Email verified')->native(false),
                    Toggle::make('marketing_opt_in')->label('Marketing emails (POPIA consent)')->inline(false),
                    Toggle::make('show_on_leaderboard')->inline(false),
                    Section::make('Activity')->columns(3)->columnSpanFull()->schema([
                        Text::make(fn (?User $record) => 'Last login: '.($record?->last_login_at?->diffForHumans() ?? 'never')),
                        Text::make(fn (?User $record) => 'Last active: '.($record?->last_activity_at?->diffForHumans() ?? 'never')),
                        Text::make(fn (?User $record) => $record?->wp_user_id ? 'Migrated from WordPress (#'.$record->wp_user_id.')' : 'Native account'),
                    ])->hiddenOn('create'),
                ]),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn ($query) => $query->with('roles')->withCount(['enrolments', 'certificates']))
            ->defaultSort('created_at', 'desc')
            ->columns([
                ImageColumn::make('avatar')->disk('public')->circular()->label('')->defaultImageUrl(fn (User $r) => 'https://ui-avatars.com/api/?background=012D6B&color=fff&name='.urlencode($r->name)),
                TextColumn::make('name')->searchable(['name', 'email', 'first_name', 'last_name'])->sortable()->weight('semibold')->description(fn (User $r) => $r->email),
                TextColumn::make('company')->searchable()->toggleable(),
                TextColumn::make('roles.name')->badge()->formatStateUsing(fn ($state) => ucwords(str_replace('_', ' ', $state)))
                    ->color(fn ($state) => match ($state) {
                        'admin' => 'danger', 'editor' => 'warning', 'group_leader', 'facilitator' => 'info', default => 'gray'
                    }),
                IconColumn::make('is_member')->label('Member')->boolean(),
                TextColumn::make('membership_status')->label('Membership')->badge()->placeholder('—')->formatStateUsing(fn ($state) => ucfirst($state))
                    ->color(fn ($state) => $state === 'active' ? 'success' : 'warning')->description(fn (User $r) => $r->membership_grade)->toggleable(),
                TextColumn::make('enrolments_count')->label('Programmes')->sortable()->alignCenter(),
                TextColumn::make('certificates_count')->label('Certs')->sortable()->alignCenter()->toggleable(),
                TextColumn::make('last_login_at')->since()->sortable()->placeholder('Never'),
                TextColumn::make('created_at')->label('Joined')->date('j M Y')->sortable()->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                SelectFilter::make('roles')->relationship('roles', 'name')->multiple()->preload(),
                TernaryFilter::make('is_member')->label('ACPM member'),
                TernaryFilter::make('is_committee')->label('Committee member'),
                Filter::make('same_name')->label('Possible duplicates (same name)')
                    ->query(fn ($query) => $query->whereIn('name', User::select('name')->groupBy('name')->havingRaw('COUNT(*) > 1'))),
                TernaryFilter::make('email_verified_at')->label('Email verified')->nullable(),
                TernaryFilter::make('wp_user_id')->label('Migrated from WordPress')->nullable(),
            ])
            ->recordActions([
                EditAction::make(),
                ActionGroup::make([
                    Action::make('impersonate')->label('Log in as')->icon(Heroicon::OutlinedFingerPrint)
                        ->visible(fn (User $r) => auth()->user()->hasRole('admin') && $r->id !== auth()->id())
                        ->url(fn (User $r) => route('impersonate.start', $r)),
                    static::enrolAction(),
                    Action::make('reset')->label('Send password reset')->icon(Heroicon::OutlinedKey)->requiresConfirmation()
                        ->action(function (User $r) {
                            Password::sendResetLink(['email' => $r->email]);
                            Notification::make()->title('Reset link sent to '.$r->email)->success()->send();
                        }),
                    Action::make('signout')->label('Sign out everywhere')->icon(Heroicon::OutlinedArrowRightStartOnRectangle)->requiresConfirmation()
                        ->action(fn (User $r) => $r->forceFill(['active_session_id' => null, 'remember_token' => null])->save()),
                    DeleteAction::make(),
                ]),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    BulkAction::make('enrol')->label('Give access to programmes')->icon(Heroicon::OutlinedAcademicCap)->modalSubmitActionLabel('Give access')
                        ->schema(AccessForm::access())
                        ->action(fn (Collection $records, array $data) => AccessForm::give($records, $data))->deselectRecordsAfterCompletion(),
                    BulkAction::make('export')->label('Export CSV')->icon(Heroicon::OutlinedArrowDownTray)
                        ->action(fn (Collection $records) => response()->streamDownload(function () use ($records) {
                            $o = fopen('php://output', 'w');
                            fputcsv($o, ['Name', 'Email', 'Company', 'Member no', 'Member', 'Programmes', 'Joined']);
                            foreach ($records as $u) {
                                fputcsv($o, [$u->name, $u->email, $u->company, $u->member_no, $u->is_member ? 'Yes' : 'No', $u->enrolments_count, $u->created_at?->toDateString()]);
                            }
                        }, 'people.csv')),
                    DeleteBulkAction::make(),
                ]),
            ]);
    }

    public static function enrolAction(): Action
    {
        return Action::make('enrol')->label('Give access to programmes')->icon(Heroicon::OutlinedAcademicCap)->modalSubmitActionLabel('Give access')
            ->schema(AccessForm::access())
            ->action(fn (User $record, array $data) => AccessForm::give([$record], $data));
    }

    public static function getRelations(): array
    {
        return [EnrolmentsRelationManager::class, AccessRelationManager::class, CertificatesRelationManager::class, CpdEntriesRelationManager::class];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListUsers::route('/'),
            'create' => CreateUser::route('/create'),
            'edit' => EditUser::route('/{record}/edit'),
        ];
    }
}
