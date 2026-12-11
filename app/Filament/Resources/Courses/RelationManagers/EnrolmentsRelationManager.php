<?php

namespace App\Filament\Resources\Courses\RelationManagers;

use App\Models\Enrolment;
use App\Models\User;
use App\Services\Certificates\CertificateService;
use App\Services\EnrolmentService;
use App\Services\ProgressService;
use Filament\Actions\Action;
use Filament\Actions\BulkAction;
use Filament\Actions\DeleteAction;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Select;
use Filament\Notifications\Notification;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Storage;

class EnrolmentsRelationManager extends RelationManager
{
    protected static string $relationship = 'enrolments';

    protected static ?string $title = 'Learners';

    public function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn ($query) => $query->with('user'))
            ->defaultSort('enrolled_at', 'desc')
            ->columns([
                TextColumn::make('user.name')->label('Learner')->searchable()->description(fn (Enrolment $r) => $r->user?->email),
                TextColumn::make('source')->badge()->color('gray'),
                TextColumn::make('progress_percent')->label('Progress')->formatStateUsing(fn ($state) => $state.'%')->sortable(),
                TextColumn::make('enrolled_at')->date('j M Y')->sortable(),
                TextColumn::make('completed_at')->date('j M Y')->placeholder('—')->sortable(),
                TextColumn::make('expires_at')->date('j M Y')->placeholder('Lifetime')->toggleable(),
            ])
            ->filters([TernaryFilter::make('completed_at')->label('Completed')->nullable()])
            ->headerActions([
                Action::make('enrol')->label('Enrol learners')->icon(Heroicon::OutlinedUserPlus)
                    ->schema([
                        Select::make('users')->label('Learners')->multiple()->searchable()->required()
                            ->getSearchResultsUsing(fn (string $search) => User::where('name', 'like', "%$search%")->orWhere('email', 'like', "%$search%")->limit(30)->get()->mapWithKeys(fn ($u) => [$u->id => "$u->name ($u->email)"]))
                            ->getOptionLabelsUsing(fn (array $values) => User::whereIn('id', $values)->get()->mapWithKeys(fn ($u) => [$u->id => "$u->name ($u->email)"])),
                        DateTimePicker::make('expires_at')->label('Access expires (optional)'),
                    ])
                    ->action(function (array $data, EnrolmentService $svc) {
                        foreach (User::whereIn('id', $data['users'])->get() as $u) {
                            $svc->enrol($u, $this->getOwnerRecord(), 'admin', array_filter(['expires_at' => $data['expires_at'] ?? null]));
                        }
                        Notification::make()->title(count($data['users']).' learner(s) enrolled')->success()->send();
                    }),
                Action::make('csv')->label('Bulk enrol (CSV)')->icon(Heroicon::OutlinedArrowUpTray)->color('gray')
                    ->modalDescription('Upload a CSV with an "email" column (optional: first_name, last_name). New accounts are created and sent a password link.')
                    ->schema([FileUpload::make('file')->disk('local')->directory('imports')->acceptedFileTypes(['text/csv', 'text/plain', 'application/vnd.ms-excel'])->required()])
                    ->action(function (array $data, EnrolmentService $svc) {
                        $n = \App\Support\BulkEnrol::fromCsv(Storage::disk('local')->path($data['file']), $this->getOwnerRecord(), $svc);
                        Notification::make()->title("$n learner(s) enrolled")->success()->send();
                    }),
            ])
            ->recordActions([
                Action::make('complete')->label('Mark complete')->icon(Heroicon::OutlinedCheckBadge)->color('success')
                    ->visible(fn (Enrolment $r) => ! $r->completed_at)->requiresConfirmation()
                    ->modalDescription('Marks every step complete, awards CPD and issues the certificate.')
                    ->action(function (Enrolment $r, ProgressService $p) {
                        foreach ($r->course->steps() as $step) {
                            $p->markComplete($r, $step, force: true);
                        }
                        Notification::make()->title('Marked complete')->success()->send();
                    }),
                Action::make('reset')->label('Reset progress')->icon(Heroicon::OutlinedArrowPath)->color('warning')->requiresConfirmation()
                    ->action(function (Enrolment $r) {
                        $r->progress()->delete();
                        $r->update(['progress_percent' => 0, 'completed_at' => null, 'last_step_type' => null, 'last_step_id' => null]);
                    }),
                DeleteAction::make()->label('Unenrol'),
            ])
            ->toolbarActions([
                BulkAction::make('unenrol')->label('Unenrol selected')->color('danger')->requiresConfirmation()->action(fn (Collection $records) => $records->each->delete()),
            ]);
    }
}
