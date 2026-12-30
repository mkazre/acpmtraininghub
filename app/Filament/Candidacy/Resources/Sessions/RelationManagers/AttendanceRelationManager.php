<?php

namespace App\Filament\Candidacy\Resources\Sessions\RelationManagers;

use App\Models\Candidate;
use App\Models\CandidateSessionAttendance;
use App\Services\Candidacy\Access;
use App\Services\Candidacy\CandidacyService;
use Filament\Actions\Action;
use Filament\Actions\BulkAction;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Collection;

/** Who is assigned to the session, who attended, their output and the mentor's review. */
class AttendanceRelationManager extends RelationManager
{
    protected static string $relationship = 'attendance';

    protected static ?string $title = 'Candidates and attendance';

    public function form(Schema $schema): Schema
    {
        return $schema->components([
            Select::make('status')->options(CandidateSessionAttendance::STATUSES)->required()->native(false),
            Textarea::make('output')->label('Exercise or case output')->rows(3)->columnSpanFull(),
            Textarea::make('review_note')->label('Mentor review')->rows(2)->columnSpanFull(),
        ]);
    }

    private function mark(Collection $records, string $status): void
    {
        foreach ($records as $a) {
            $a->update(['status' => $status]);
            app(CandidacyService::class)->event($a->candidate, 'session', CandidateSessionAttendance::STATUSES[$status].': '.$this->getOwnerRecord()->title, null, true);
        }
    }

    public function table(Table $table): Table
    {
        $manage = Access::canManage(auth()->user());

        return $table
            ->columns([
                TextColumn::make('candidate.reference')->label('Reference'),
                TextColumn::make('candidate.user.name')->label('Candidate')->weight('semibold'),
                TextColumn::make('status')->badge()->formatStateUsing(fn ($state) => CandidateSessionAttendance::STATUSES[$state] ?? $state)
                    ->color(fn ($state) => match ($state) {
                        'attended' => 'success', 'absent' => 'danger', default => 'gray'
                    }),
                TextColumn::make('output')->limit(80)->placeholder('—')->wrap(),
                TextColumn::make('review_note')->label('Mentor review')->limit(60)->placeholder('—')->wrap(),
            ])
            ->headerActions([
                Action::make('assign')->label('Assign candidates')->icon(Heroicon::OutlinedUserPlus)->visible($manage)
                    ->schema([Select::make('candidates')->label('Candidates')->multiple()->searchable()
                        ->options(fn () => Candidate::open()->with('user')->get()->mapWithKeys(fn ($c) => [$c->id => $c->name.' · '.$c->reference]))
                        ->helperText('Leave empty to assign every open candidate in the session\'s cohort.')])
                    ->action(function (array $data) {
                        $session = $this->getOwnerRecord();
                        $ids = $data['candidates'] ?: Candidate::open()->when($session->cohort_id, fn ($q) => $q->where('cohort_id', $session->cohort_id))->pluck('id')->all();
                        $n = 0;
                        foreach ($ids as $id) {
                            $n += CandidateSessionAttendance::firstOrCreate(['session_id' => $session->id, 'candidate_id' => $id], ['status' => 'assigned'])->wasRecentlyCreated ? 1 : 0;
                        }
                        Notification::make()->title($n.' assigned')->success()->send();
                    }),
            ])
            ->recordActions([EditAction::make()->visible($manage), DeleteAction::make()->label('Remove')->visible($manage)])
            ->toolbarActions($manage ? [
                BulkAction::make('attended')->label('Mark attended')->icon(Heroicon::OutlinedCheck)->action(fn (Collection $records) => $this->mark($records, 'attended')),
                BulkAction::make('absent')->label('Mark absent')->icon(Heroicon::OutlinedXMark)->action(fn (Collection $records) => $this->mark($records, 'absent')),
                BulkAction::make('excused')->label('Mark excused')->action(fn (Collection $records) => $this->mark($records, 'excused')),
            ] : []);
    }
}
