<?php

namespace App\Filament\Resources\Companies\RelationManagers;

use App\Models\CompanyMember;
use App\Services\CompanyService;
use Filament\Actions\Action;
use Filament\Actions\BulkAction;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\ToggleColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Collection;

class MembersRelationManager extends RelationManager
{
    protected static string $relationship = 'members';

    protected static ?string $title = 'People';

    public function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn ($query) => $query->with('user'))
            ->columns([
                TextColumn::make('email')->label('Person')->state(fn (CompanyMember $r) => $r->display_name)->description(fn (CompanyMember $r) => $r->email)->searchable(['email', 'first_name', 'last_name']),
                TextColumn::make('status')->badge()->formatStateUsing(fn ($state) => CompanyMember::STATUSES[$state] ?? $state)
                    ->color(fn ($state) => match ($state) { 'active' => 'success', 'requested' => 'warning', 'declined', 'removed' => 'danger', default => 'gray' }),
                TextColumn::make('source')->formatStateUsing(fn ($state) => ['glueup' => 'Glue Up', 'import' => 'Glue Up export', 'signup' => 'Sign-up', 'invite' => 'Invited', 'admin' => 'ACPM'][$state] ?? $state)->color('gray'),
                ToggleColumn::make('can_manage')->label('Can manage'),
                TextColumn::make('decided_by')->label('Decided by')->placeholder('—')->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([SelectFilter::make('status')->options(CompanyMember::STATUSES)])
            ->headerActions([
                Action::make('add')->label('Add person')->icon(Heroicon::OutlinedUserPlus)
                    ->schema([
                        TextInput::make('email')->email()->required(), TextInput::make('first_name'), TextInput::make('last_name'),
                        Toggle::make('now')->label('Link straight away')->helperText('Off = the person gets an invitation and has to accept.'),
                    ])
                    ->action(function (array $data, CompanyService $svc) {
                        $member = $svc->invite($this->getOwnerRecord(), $data['email'], auth()->user(), $data['first_name'], $data['last_name']);
                        if ($data['now']) {
                            $member->update(['status' => 'active', 'source' => 'admin', 'decided_at' => now(), 'decided_by' => auth()->user()->name]);
                        }
                        Notification::make()->title('Added and emailed')->success()->send();
                    }),
            ])
            ->recordActions([
                Action::make('approve')->icon(Heroicon::OutlinedCheck)->color('success')
                    ->visible(fn (CompanyMember $r) => $r->status === 'requested')
                    ->action(function (CompanyMember $r, CompanyService $svc) {
                        $svc->decide($r, true, auth()->user()->name);
                        $r->refresh()->status === 'active' ? Notification::make()->title('Approved')->success()->send()
                            : Notification::make()->title('This person must verify their email address first')->warning()->send();
                    }),
                Action::make('decline')->color('gray')->visible(fn (CompanyMember $r) => $r->status === 'requested')
                    ->action(fn (CompanyMember $r, CompanyService $svc) => $svc->decide($r, false, auth()->user()->name)),
                Action::make('invite')->label('Invite')->icon(Heroicon::OutlinedEnvelope)->visible(fn (CompanyMember $r) => in_array($r->status, ['listed', 'invited']))
                    ->action(function (CompanyMember $r, CompanyService $svc) {
                        $svc->invite($this->getOwnerRecord(), $r->email, auth()->user());
                        Notification::make()->title('Invitation sent')->success()->send();
                    }),
                Action::make('remove')->color('danger')->requiresConfirmation()->visible(fn (CompanyMember $r) => ! in_array($r->status, ['removed', 'declined']))
                    ->modalDescription('Unused tokens go back to the company.')
                    ->action(fn (CompanyMember $r, CompanyService $svc) => $svc->remove($r)),
            ])
            ->toolbarActions([
                BulkAction::make('inviteAll')->label('Invite selected')->icon(Heroicon::OutlinedEnvelope)->requiresConfirmation()
                    ->action(function (Collection $records, CompanyService $svc) {
                        $todo = $records->where('status', 'listed');
                        $todo->each(fn ($r) => $svc->invite($this->getOwnerRecord(), $r->email, auth()->user()));
                        Notification::make()->title($todo->count().' invited')->success()->send();
                    })->deselectRecordsAfterCompletion(),
            ]);
    }
}
