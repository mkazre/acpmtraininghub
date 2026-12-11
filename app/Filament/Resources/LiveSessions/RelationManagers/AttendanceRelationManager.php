<?php

namespace App\Filament\Resources\LiveSessions\RelationManagers;

use App\Models\SessionAttendance;
use App\Models\User;
use App\Services\CompletionService;
use Filament\Actions\Action;
use Filament\Actions\BulkAction;
use Filament\Actions\DeleteAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Collection;

class AttendanceRelationManager extends RelationManager
{
    protected static string $relationship = 'attendance';

    protected static ?string $title = 'Attendance & CPD';

    public function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn ($query) => $query->with('user'))
            ->columns([
                TextColumn::make('user.name')->label('Learner')->searchable()->description(fn ($record) => $record->user?->email),
                TextColumn::make('minutes')->suffix(' min'),
                IconColumn::make('attended')->boolean(),
                TextColumn::make('marked_at')->dateTime('j M Y H:i'),
            ])
            ->headerActions([
                Action::make('mark')->label('Mark attendance')->icon(Heroicon::OutlinedCheckCircle)
                    ->modalDescription('Marks learners as attended and awards the session’s CPD credits to their ledger.')
                    ->schema([
                        Select::make('users')->label('Attendees')->multiple()->searchable()->required()
                            ->options(fn () => User::whereHas('enrolments', fn ($query) => $query->where('course_id', $this->getOwnerRecord()->course_id))->orderBy('name')->pluck('name', 'id'))
                            ->helperText('Shows learners enrolled in this programme.'),
                        TextInput::make('minutes')->numeric()->default(fn () => $this->getOwnerRecord()->ends_at ? $this->getOwnerRecord()->starts_at->diffInMinutes($this->getOwnerRecord()->ends_at) : 60),
                    ])
                    ->action(function (array $data, CompletionService $svc) {
                        $n = 0;
                        foreach (User::whereIn('id', $data['users'])->get() as $u) {
                            $svc->awardAttendance($this->getOwnerRecord(), $u, (int) $data['minutes']) && $n++;
                        }
                        Notification::make()->title(count($data['users']).' marked present')->body("$n CPD entr".($n === 1 ? 'y' : 'ies').' created.')->success()->send();
                    }),
            ])
            ->recordActions([DeleteAction::make()])
            ->toolbarActions([BulkAction::make('remove')->color('danger')->requiresConfirmation()->action(fn (Collection $r) => $r->each->delete())]);
    }
}
