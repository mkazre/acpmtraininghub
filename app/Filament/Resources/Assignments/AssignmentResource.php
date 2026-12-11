<?php

namespace App\Filament\Resources\Assignments;

use App\Filament\Resources\Assignments\Pages\ListAssignments;
use App\Models\Assignment;
use App\Notifications\LmsNotification;
use App\Services\EnrolmentService;
use App\Services\ProgressService;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Support\Facades\Storage;

class AssignmentResource extends Resource
{
    protected static ?string $model = Assignment::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedDocumentArrowUp;

    protected static string|\UnitEnum|null $navigationGroup = 'Learners';

    protected static ?int $navigationSort = 6;

    public static function getNavigationBadge(): ?string
    {
        $n = Assignment::where('status', 'pending')->count();

        return $n ?: null;
    }

    public static function getNavigationBadgeColor(): ?string
    {
        return 'warning';
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('created_at', 'desc')
            ->modifyQueryUsing(fn ($query) => $query->with(['user', 'lesson.course']))
            ->columns([
                TextColumn::make('user.name')->label('Learner')->searchable()->description(fn ($record) => $record->user?->email),
                TextColumn::make('lesson.title')->label('Lesson')->wrap()->description(fn ($record) => $record->lesson?->course?->title),
                TextColumn::make('original_name')->label('File')->limit(30),
                TextColumn::make('status')->badge()->color(fn ($state) => match ($state) { 'approved' => 'success', 'rejected' => 'danger', default => 'warning' }),
                TextColumn::make('grade')->placeholder('—'),
                TextColumn::make('created_at')->label('Submitted')->since()->sortable(),
            ])
            ->filters([SelectFilter::make('status')->options(['pending' => 'Awaiting review', 'approved' => 'Approved', 'rejected' => 'Needs resubmission'])->default('pending')])
            ->recordActions([
                Action::make('download')->icon(Heroicon::OutlinedArrowDownTray)->label('File')
                    ->action(fn (Assignment $r) => Storage::disk('local')->download($r->file_path, $r->original_name)),
                Action::make('grade')->label('Review')->icon(Heroicon::OutlinedPencilSquare)->color('warning')
                    ->fillForm(fn (Assignment $r) => $r->only('status', 'grade', 'feedback'))
                    ->schema([
                        Radio::make('status')->options(['approved' => 'Approve', 'rejected' => 'Ask for resubmission'])->required()->inline(),
                        TextInput::make('grade')->numeric()->helperText(fn (Assignment $r) => $r->lesson?->assignment_points ? 'Out of '.$r->lesson->assignment_points : null),
                        Textarea::make('feedback')->rows(4),
                    ])
                    ->action(function (Assignment $r, array $data, EnrolmentService $enrol, ProgressService $progress) {
                        $r->update($data + ['graded_by' => auth()->id(), 'graded_at' => now()]);
                        if ($data['status'] === 'approved' && ($e = $enrol->enrolment($r->user, $r->lesson->course))) {
                            $progress->markComplete($e, $r->lesson, true);
                        }
                        $r->user->notify(new LmsNotification('assignment_graded', [
                            'subject' => 'Your assignment has been reviewed',
                            'heading' => $data['status'] === 'approved' ? 'Assignment approved' : 'Please resubmit your assignment',
                            'lines' => ['Lesson: '.$r->lesson->title, $data['feedback'] ? 'Feedback: '.$data['feedback'] : null],
                            'action' => ['Open lesson', route('lessons.show', [$r->lesson->course, $r->lesson])],
                        ]));
                    }),
            ]);
    }

    public static function getPages(): array
    {
        return ['index' => ListAssignments::route('/')];
    }
}
