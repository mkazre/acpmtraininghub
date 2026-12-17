<?php

namespace App\Filament\Resources\Companies;

use App\Filament\Concerns\AdminOnly;
use App\Filament\Resources\Companies\Pages\CreateCompany;
use App\Filament\Resources\Companies\Pages\EditCompany;
use App\Filament\Resources\Companies\Pages\ListCompanies;
use App\Filament\Resources\Companies\RelationManagers\BatchesRelationManager;
use App\Filament\Resources\Companies\RelationManagers\GrantsRelationManager;
use App\Filament\Resources\Companies\RelationManagers\MembersRelationManager;
use App\Filament\Support\PersonFields;
use App\Models\Company;
use App\Models\GlueUpMember;
use App\Models\User;
use BackedEnum;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Text;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;

class CompanyResource extends Resource
{
    use AdminOnly;

    protected static ?string $model = Company::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedBuildingOffice2;

    protected static string|\UnitEnum|null $navigationGroup = 'Learners';

    protected static ?string $navigationLabel = 'Corporate accounts';

    protected static ?string $modelLabel = 'corporate account';

    protected static ?string $slug = 'corporate-accounts';

    protected static ?int $navigationSort = 3;

    protected static ?string $recordTitleAttribute = 'name';

    public static function getNavigationBadge(): ?string
    {
        return (string) Company::where('status', 'pending')->count() ?: null;
    }

    public static function form(Schema $schema): Schema
    {
        $label = fn (User $u) => "$u->name ($u->email)";

        return $schema->components([
            Section::make('Company')->columns(2)->columnSpanFull()->schema([
                TextInput::make('name')->required()->maxLength(190),
                Select::make('status')->options(Company::STATUSES)->required()->default('active')->selectablePlaceholder(false)->helperText('Staff can only use tokens while the account is active.'),
                Select::make('contact_user_id')->label('Main contact (account)')->searchable()
                    ->getSearchResultsUsing(fn (string $search) => User::where('name', 'like', "%$search%")->orWhere('email', 'like', "%$search%")->limit(30)->get()->mapWithKeys(fn ($u) => [$u->id => $label($u)]))
                    ->getOptionLabelUsing(fn ($value) => ($u = User::find($value)) ? $label($u) : null)
                    ->helperText('Manages staff and tokens, and approves new people.'),
                TextInput::make('contact_email')->label('Main contact email')->email()->helperText('No account yet? Enter the address here. Whoever signs up with it becomes the main contact.'),
                TextInput::make('registration_no')->label('Registration number'),
                TextInput::make('vat_number')->label('VAT number'),
                TextInput::make('phone')->tel(),
                TextInput::make('address'),
                Toggle::make('is_listed')->label('Suggest this company at sign-up')->default(true)->helperText('Only the name is shown to the public.'),
                Textarea::make('notes')->label('Internal notes')->rows(2)->columnSpanFull(),
            ]),
            Section::make('ACPM corporate membership')->columns(2)->columnSpanFull()->collapsible()->schema([
                Select::make('membership_status')->label('Status')->options(GlueUpMember::STATUSES)->placeholder('Not a member')->live()->helperText('With a "Valid until" date, the status follows that date and the renewal rules under ACPM members.'),
                TextInput::make('membership_type')->label('Membership')->datalist(['Full Corporate Member', 'Associate Corporate Member'])->maxLength(120),
                TextInput::make('member_no')->label('Membership number')->maxLength(60),
                DatePicker::make('membership_expires_at')->label('Valid until')->native(false)->displayFormat('j F Y'),
                DatePicker::make('member_since')->label('Member since')->native(false)->displayFormat('j F Y'),
                TextInput::make('certificate_url')->label('PrivySeal certificate link')->url()->maxLength(300),
            ]),
            Section::make('More details')->columns(2)->columnSpanFull()->collapsed()->schema([
                TextInput::make('email')->label('General email')->email()->maxLength(190), TextInput::make('website')->url()->maxLength(190),
                TextInput::make('contact_phone')->label('Phone of the contact person')->maxLength(60), TextInput::make('city')->maxLength(120),
                TextInput::make('province')->datalist(PersonFields::PROVINCES)->maxLength(60), TextInput::make('postal_code')->maxLength(30),
                TextInput::make('country')->maxLength(60), Toggle::make('is_sponsor')->label('Event sponsor')->inline(false),
                Text::make(fn (?Company $record) => match (true) {
                    (bool) $record?->glueup_id => 'Connected to Glue Up.',
                    (bool) $record?->glueup_company_id => 'From the Glue Up export'.($record->glueup_created_at ? ', in Glue Up since '.$record->glueup_created_at->format('j F Y') : '').'.',
                    default => 'Not linked to Glue Up.',
                })->columnSpanFull()->hiddenOn('create'),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('name')
            ->modifyQueryUsing(fn ($query) => $query->with('contact')->withCount(['members' => fn ($q) => $q->whereNotIn('status', ['declined', 'removed'])]))
            ->columns([
                TextColumn::make('name')->searchable()->sortable()->weight('semibold')->wrap(),
                TextColumn::make('contact_email')->label('Main contact')->state(fn (Company $r) => $r->contact?->name ?? $r->contact_name ?? '—')
                    ->description(fn (Company $r) => $r->contact ? $r->contact->email : ($r->contact_email ? $r->contact_email : null))->searchable(),
                TextColumn::make('members_count')->label('People')->alignCenter()->sortable(),
                TextColumn::make('tokens')->label('Tokens left')->state(fn (Company $r) => ($t = $r->tokenSummary())['available'].' of '.$t['total'])->alignCenter(),
                TextColumn::make('membership_status')->label('ACPM membership')->badge()->placeholder('None')->formatStateUsing(fn ($state) => GlueUpMember::STATUSES[$state] ?? $state)
                    ->color(fn ($state) => ['active' => 'success', 'due' => 'warning'][$state] ?? 'gray')
                    ->description(fn (Company $r) => implode(', ', array_filter([str_replace(' Corporate Member', '', (string) $r->membership_type), $r->membership_expires_at ? 'until '.$r->membership_expires_at->format('j M Y') : null]))),
                TextColumn::make('status')->badge()->formatStateUsing(fn ($state) => Company::STATUSES[$state] ?? $state)
                    ->color(fn ($state) => match ($state) { 'active' => 'success', 'pending' => 'warning', default => 'danger' }),
            ])
            ->filters([
                SelectFilter::make('status')->options(Company::STATUSES),
                SelectFilter::make('membership_status')->label('ACPM membership')->options(GlueUpMember::STATUSES),
                SelectFilter::make('province')->multiple()->options(fn () => Company::whereNotNull('province')->distinct()->orderBy('province')->pluck('province', 'province')),
            ])
            ->recordActions([EditAction::make()]);
    }

    public static function getRelations(): array
    {
        return [MembersRelationManager::class, BatchesRelationManager::class, GrantsRelationManager::class];
    }

    public static function getPages(): array
    {
        return ['index' => ListCompanies::route('/'), 'create' => CreateCompany::route('/create'), 'edit' => EditCompany::route('/{record}/edit')];
    }
}
