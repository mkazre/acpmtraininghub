<?php

namespace App\Filament\Resources\GlueUpMembers;

use App\Filament\Concerns\AdminOnly;
use App\Filament\Resources\GlueUpMembers\Pages\ManageGlueUpMembers;
use App\Models\GlueUpMember;
use App\Notifications\LmsNotification;
use App\Services\KnownPerson;
use BackedEnum;
use Filament\Actions\BulkAction;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Notification as Mailer;

/** Members as they are in Glue Up. Read only: changes are made in Glue Up and copied here every hour. */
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

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('last_name')
            ->columns([
                TextColumn::make('last_name')->label('Name')->state(fn (GlueUpMember $r) => trim($r->first_name.' '.$r->last_name) ?: '—')->description(fn (GlueUpMember $r) => $r->email)
                    ->searchable(['first_name', 'last_name', 'email'])->sortable(),
                TextColumn::make('company')->searchable()->placeholder('—'),
                TextColumn::make('membership_type')->label('Membership')->placeholder('—'),
                TextColumn::make('is_active')->label('Status')->badge()->formatStateUsing(fn ($state) => $state ? 'Active' : 'Lapsed')->color(fn ($state) => $state ? 'success' : 'warning'),
                TextColumn::make('member_since')->label('Since')->date('j M Y')->placeholder('—')->sortable(),
                IconColumn::make('user_id')->label('Has account')->state(fn (GlueUpMember $r) => (bool) $r->user_id)->boolean(),
            ])
            ->filters([
                TernaryFilter::make('is_active')->label('Membership')->trueLabel('Active')->falseLabel('Lapsed'),
                TernaryFilter::make('user_id')->label('Has an account')->nullable(),
                SelectFilter::make('membership_type')->options(fn () => GlueUpMember::whereNotNull('membership_type')->distinct()->pluck('membership_type', 'membership_type')),
            ])
            ->toolbarActions([
                BulkAction::make('invite')->label('Invite to the Training Hub')->icon(Heroicon::OutlinedEnvelope)->requiresConfirmation()
                    ->modalDescription('Emails the selected people a link to set a password. People who already have an account, or whose membership has lapsed, are skipped.')
                    ->action(function (Collection $records, KnownPerson $known) {
                        $todo = $records->where('is_active', true)->whereNull('user_id')->whereNotNull('email')->unique('email');
                        foreach ($todo as $member) {
                            Mailer::route('mail', $member->email)->notify(new LmsNotification('account_link', [
                                'subject' => 'Your ACPM Training Hub account is ready',
                                'heading' => 'Hello'.($member->first_name ? ' '.$member->first_name : ''),
                                'lines' => ['As an ACPM member you can use the ACPM Training Hub for your CPD, with member prices where they apply.', 'Use the button to check your details and choose a password. The link works for 14 days.'],
                                'action' => ['Set up my account', $known->claimUrl($member->email, 14 * 24 * 60)],
                            ]));
                        }
                        Notification::make()->title($todo->count().' invited')->success()->send();
                    })->deselectRecordsAfterCompletion(),
            ])
            ->emptyStateHeading('No members yet')->emptyStateDescription('Connect Glue Up under System, Glue Up and switch on "Recognise ACPM members automatically".');
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function getPages(): array
    {
        return ['index' => ManageGlueUpMembers::route('/')];
    }
}
