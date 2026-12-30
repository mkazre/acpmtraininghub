<?php

namespace App\Filament\Candidacy\Resources\Candidates\RelationManagers;

use App\Models\Candidacy\Competency;
use App\Models\CandidateAction;
use App\Services\Candidacy\Access;
use App\Services\Candidacy\CandidacyService;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;

/** Every action on the case: IDP actions, gaps, programme tasks and Council follow-ups, with owner, due date and its source. */
class ActionsRelationManager extends RelationManager
{
    protected static string $relationship = 'actions';

    protected static ?string $title = 'Actions';

    public static function getBadge($ownerRecord, string $pageClass): ?string
    {
        return (string) ($ownerRecord->actions()->open()->count() ?: '') ?: null;
    }

    public function isReadOnly(): bool
    {
        return ! Access::canManage(auth()->user());
    }

    public function form(Schema $schema): Schema
    {
        return $schema->columns(2)->components([
            TextInput::make('title')->required()->maxLength(250)->columnSpanFull(),
            Select::make('kind')->options(CandidateAction::KINDS)->required()->native(false)->default('admin'),
            Select::make('competency_id')->label('Competency area')->options(fn () => Competency::ordered()->get()->mapWithKeys(fn ($c) => [$c->id => $c->label()]))->native(false),
            Select::make('module_id')->label('Learning module')->relationship('module', 'title')->native(false),
            Select::make('track_id')->label('Track')->relationship('track', 'title')->native(false),
            Select::make('owner_role')->label('Owner')->options(CandidateAction::OWNERS)->required()->native(false)->default('coordinator'),
            Select::make('owner_id')->label('Person (optional)')->relationship('owner', 'name')->searchable()->helperText('Left empty, it goes to the person in that role on this case.'),
            DatePicker::make('due_on')->label('Due')->native(false)->displayFormat('d/m/Y'),
            TextInput::make('due_source')->label('Due date source')->placeholder('Programme date, or the Council deadline and where it is documented')->maxLength(190),
            TextInput::make('stage_of_work')->maxLength(190),
            Toggle::make('blocking')->label('Blocks progress'),
            Textarea::make('description')->rows(3)->columnSpanFull(),
        ]);
    }

    public function table(Table $table): Table
    {
        $service = app(CandidacyService::class);

        return $table
            ->defaultSort(fn ($query) => $query->orderByRaw("case when status = 'open' then 0 else 1 end")->orderByRaw('due_on is null')->orderBy('due_on'))
            ->columns([
                TextColumn::make('title')->weight('semibold')->wrap()->description(fn (CandidateAction $a) => $a->competency?->label()),
                TextColumn::make('kind')->formatStateUsing(fn ($state) => CandidateAction::KINDS[$state] ?? $state)->toggleable(),
                TextColumn::make('owner')->label('Owner')->state(fn (CandidateAction $a) => $a->ownerLabel()),
                TextColumn::make('due_on')->label('Due')->date('j M Y')->placeholder('—')->description(fn (CandidateAction $a) => $a->isOverdue() ? (int) $a->due_on->diffInDays(today()).' days overdue' : $a->due_source)
                    ->color(fn (CandidateAction $a) => $a->isOverdue() ? 'danger' : null),
                IconColumn::make('blocking')->boolean()->trueIcon(Heroicon::OutlinedNoSymbol)->falseIcon('')->trueColor('danger'),
                TextColumn::make('status')->badge()->color(fn ($state) => match ($state) {
                    'open' => 'warning', 'done' => 'success', default => 'gray'
                }),
                TextColumn::make('created_at')->label('Opened')->since()->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([SelectFilter::make('status')->options(['open' => 'Open', 'done' => 'Done', 'cancelled' => 'Cancelled'])->default('open')])
            ->headerActions([CreateAction::make()->label('Add action')->mutateDataUsing(fn (array $data) => $data + ['status' => 'open'])->after(fn () => $service->refresh($this->getOwnerRecord()))])
            ->recordActions([
                Action::make('done')->label(fn (CandidateAction $a) => $a->status === 'open' ? 'Done' : 'Reopen')->icon(Heroicon::OutlinedCheck)
                    ->action(function (CandidateAction $a) use ($service) {
                        $a->status === 'open' ? $service->closeAction($a, auth()->user()) : $a->update(['status' => 'open', 'done_at' => null, 'done_by' => null]);
                        $service->event($a->candidate, 'action', ($a->fresh()->status === 'done' ? 'Action done: ' : 'Action reopened: ').$a->title, null, $a->owner_role === 'candidate');
                        $service->refresh($a->candidate);
                    }),
                EditAction::make()->after(fn () => $service->refresh($this->getOwnerRecord())),
                Action::make('cancel')->label('Cancel')->color('gray')->requiresConfirmation()->visible(fn (CandidateAction $a) => $a->status === 'open')
                    ->action(fn (CandidateAction $a) => $a->update(['status' => 'cancelled'])),
            ]);
    }
}
