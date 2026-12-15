<?php

namespace App\Filament\Resources\Companies;

use App\Filament\Concerns\AdminOnly;
use App\Filament\Resources\Companies\Pages\CreateCompany;
use App\Filament\Resources\Companies\Pages\EditCompany;
use App\Filament\Resources\Companies\Pages\ListCompanies;
use App\Filament\Resources\Companies\RelationManagers\BatchesRelationManager;
use App\Filament\Resources\Companies\RelationManagers\GrantsRelationManager;
use App\Filament\Resources\Companies\RelationManagers\MembersRelationManager;
use App\Models\Company;
use App\Models\User;
use BackedEnum;
use Filament\Actions\EditAction;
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
                Text::make(fn (?Company $record) => $record?->glueup_id
                    ? 'From Glue Up: '.($record->membership_type ?: 'corporate member').', '.$record->membership_status.($record->member_since ? ', member since '.$record->member_since->format('j F Y') : '').'.'
                    : 'Not linked to Glue Up.')->hiddenOn('create'),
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
                    ->description(fn (Company $r) => $r->contact ? $r->contact->email : ($r->contact_email ? $r->contact_email.' (no account yet)' : null))->searchable(),
                TextColumn::make('members_count')->label('People')->alignCenter()->sortable(),
                TextColumn::make('tokens')->label('Tokens left')->state(fn (Company $r) => ($t = $r->tokenSummary())['available'].' of '.$t['total'])->alignCenter(),
                TextColumn::make('membership_status')->label('ACPM membership')->badge()->placeholder('None')->formatStateUsing(fn ($state) => ucfirst($state))
                    ->color(fn ($state) => $state === 'active' ? 'success' : 'warning')->description(fn (Company $r) => $r->membership_type),
                TextColumn::make('status')->badge()->formatStateUsing(fn ($state) => Company::STATUSES[$state] ?? $state)
                    ->color(fn ($state) => match ($state) { 'active' => 'success', 'pending' => 'warning', default => 'danger' }),
            ])
            ->filters([
                SelectFilter::make('status')->options(Company::STATUSES),
                SelectFilter::make('membership_status')->label('ACPM membership')->options(['active' => 'Active', 'lapsed' => 'Lapsed']),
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
