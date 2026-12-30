<?php

namespace App\Filament\Candidacy\Resources\Candidates;

use App\Filament\Candidacy\Concerns\CandidacyStaff;
use App\Filament\Candidacy\Resources\Candidates\Pages\EditCandidate;
use App\Filament\Candidacy\Resources\Candidates\Pages\ListCandidates;
use App\Filament\Candidacy\Resources\Candidates\Pages\ViewCandidate;
use App\Models\Candidacy\Route;
use App\Models\Candidacy\Stage;
use App\Models\Candidate;
use App\Models\CandidateAction;
use App\Services\Candidacy\Progress;
use BackedEnum;
use Filament\Actions\EditAction;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

/** The candidate register: every case, filterable by cohort, employer, mentor, stream, registration status, stage and exception. */
class CandidateResource extends Resource
{
    use CandidacyStaff;

    protected static ?string $model = Candidate::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedIdentification;

    protected static string|\UnitEnum|null $navigationGroup = 'Structured Candidacy';

    protected static ?string $navigationLabel = 'Candidate register';

    protected static ?string $modelLabel = 'candidate';

    protected static ?int $navigationSort = 2;

    protected static ?string $recordTitleAttribute = 'reference';

    public static function canCreate(): bool
    {
        return false; // cases open when the intake form arrives
    }

    public static function getNavigationBadge(): ?string
    {
        return (string) (static::queues()['awaiting_verification'][1](Candidate::open())->count() ?: '') ?: null;
    }

    public static function getNavigationBadgeTooltip(): ?string
    {
        return 'Intake forms awaiting verification';
    }

    /**
     * The exception queues ACPM works from. Used by the register's filter, the overview page and its counts.
     *
     * @return array<string, array{0: string, 1: \Closure(Builder): Builder}>
     */
    public static function queues(): array
    {
        $returned = fn ($q) => $q->where('status', 'open')->where('owner_role', 'candidate')->where(fn ($k) => $k->where('system_key', 'intake_return')->orWhere('system_key', 'like', 'evidence_return:%')->orWhere('system_key', 'like', 'form:%'));

        return [
            'awaiting_verification' => ['Intake awaiting verification', fn (Builder $q) => $q->whereNotNull('intake_submitted_at')->whereNull('intake_verified_at')],
            'no_mentor' => ['Active without a mentor', fn (Builder $q) => $q->whereNotNull('released_at')->whereNull('mentor_id')],
            'unassigned' => ['Without a coordinator', fn (Builder $q) => $q->whereNull('coordinator_id')],
            'overdue' => ['With overdue actions', fn (Builder $q) => $q->whereHas('actions', fn ($a) => $a->overdue())],
            'evidence_review' => ['Evidence awaiting review', fn (Builder $q) => $q->whereHas('evidence', fn ($e) => $e->whereIn('status', ['submitted', 'supervisor_verified', 'mentor_reviewed']))],
            'forms_review' => ['Forms awaiting review', fn (Builder $q) => $q->whereHas('submissions', fn ($s) => $s->where('status', 'submitted'))],
            'returned' => ['Returned to the candidate', fn (Builder $q) => $q->whereHas('actions', $returned)],
            'idp_pending' => ['Plans awaiting agreement', fn (Builder $q) => $q->whereHas('idps', fn ($i) => $i->where('status', 'submitted'))],
            'readiness' => ['Readiness reviews', fn (Builder $q) => $q->whereIn('stage_id', Stage::where('completes_when', 'ready')->pluck('id'))],
            'council_waiting' => ['Council cases awaiting response', fn (Builder $q) => $q->where(fn ($w) => $w->where('blocker', 'like', '%Council%')
                ->orWhere(fn ($s) => $s->whereNotNull('submitted_at')->whereNull('outcome_at'))
                ->orWhereHas('actions', fn ($a) => $a->open()->where('owner_role', 'council')))],
            'review_due' => ['Review dates due in 14 days or passed', fn (Builder $q) => $q->whereNotNull('next_review_on')->whereDate('next_review_on', '<=', today()->addDays(14))],
        ];
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(3)->components([
            Section::make('Programme')->columnSpan(2)->columns(2)->schema([
                Select::make('cohort_id')->label('Cohort')->relationship('cohort', 'name')->native(false),
                TextInput::make('rules_version')->label('Council rules version')->maxLength(190),
                Select::make('stream')->label('Verified stream')->options(Candidate::STREAMS)->native(false)->placeholder('Not yet verified'),
                Select::make('council_status')->label('Verified Council status')->options(fn () => Route::ordered()->pluck('council_status', 'council_status'))->native(false)->placeholder('Not yet verified'),
                Select::make('route_id')->label('Route')->relationship('route', 'title')->native(false),
                TextInput::make('council_category')->label('Council category')->maxLength(190),
                TextInput::make('registration_number')->label('Council registration number')->maxLength(190),
                TextInput::make('blocker')->label('Current blocker')->maxLength(190)->helperText('E.g. Awaiting Council clarification. Leave empty when nothing blocks progress.'),
                DatePicker::make('next_review_on')->label('Next review')->native(false)->displayFormat('d/m/Y'),
                Select::make('status')->options(['open' => 'Open', 'closed' => 'Closed'])->required()->native(false),
            ]),
            Section::make('Workplace')->columnSpan(1)->schema([
                TextInput::make('employer')->maxLength(190),
                TextInput::make('job_title')->maxLength(190),
                TextInput::make('province')->maxLength(190),
            ]),
            Section::make('Registration periods')->columnSpanFull()->description('Record each historical period as active candidature, before registration or during an interruption. Track Council recognition separately.')->schema([
                self::periodsRepeater(),
            ]),
            Textarea::make('notes')->label('Internal notes')->rows(4)->columnSpanFull()->helperText('Only ACPM staff see these.'),
        ]);
    }

    public static function periodsRepeater(): Repeater
    {
        return Repeater::make('registration_periods')->hiddenLabel()->columns(4)->defaultItems(0)->addActionLabel('Add a period')->reorderable()
            ->schema([
                DatePicker::make('from')->native(false)->displayFormat('d/m/Y')->format('d/m/Y')->required(),
                DatePicker::make('to')->native(false)->displayFormat('d/m/Y')->format('d/m/Y')->placeholder('Present'),
                Select::make('treatment')->options(array_combine($t = ['Active candidature', 'Before registration', 'During an interruption'], $t))->required()->native(false),
                TextInput::make('recognition')->label('Council recognition')->maxLength(190),
            ]);
    }

    public static function table(Table $table): Table
    {
        $progress = app(Progress::class);
        $cache = [];
        $next = function (Candidate $c) use ($progress, &$cache): ?CandidateAction {
            if (! array_key_exists($c->id, $cache)) {
                $cache[$c->id] = $progress->nextAction($c);
            }

            return $cache[$c->id];
        };

        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['user', 'cohort', 'stage', 'mentor', 'route']))
            ->defaultSort('last_activity_at', 'desc')
            ->columns([
                TextColumn::make('user.name')->label('Candidate')->weight('semibold')->description(fn (Candidate $c) => $c->reference)
                    ->searchable(query: fn (Builder $query, string $search) => $query->where(fn ($w) => $w->where('reference', 'like', "%$search%")->orWhereHas('user', fn ($u) => $u->where('name', 'like', "%$search%")->orWhere('email', 'like', "%$search%")))),
                TextColumn::make('cohort.name')->label('Cohort')->placeholder('—')->toggleable(),
                TextColumn::make('stream')->label('Stream')->state(fn (Candidate $c) => $c->stream ?: ($c->stream_claimed ? $c->stream_claimed.' ?' : null))->placeholder('—')
                    ->tooltip(fn (Candidate $c) => $c->stream ? 'Verified' : 'As stated on the intake form, not yet verified'),
                TextColumn::make('council_status')->label('Council status')->state(fn (Candidate $c) => $c->council_status ?: ($c->council_status_claimed ? $c->council_status_claimed.' ?' : null))->placeholder('—')->wrap(),
                TextColumn::make('stage.short_title')->label('Stage')->state(fn (Candidate $c) => $c->stage?->label())->badge()->color('primary'),
                TextColumn::make('blocker')->label('Blocker')->placeholder('—')->color('danger')->wrap()->toggleable(),
                TextColumn::make('next_action')->label('Next action')->state(fn (Candidate $c) => $next($c)?->title)->placeholder('—')->wrap()->limit(70),
                TextColumn::make('action_owner')->label('Owner')->state(fn (Candidate $c) => $next($c)?->ownerLabel())->placeholder('—'),
                TextColumn::make('due')->label('Due')->state(fn (Candidate $c) => $next($c)?->due_on)->date('j M Y')->placeholder('—')
                    ->color(fn (Candidate $c) => $next($c)?->isOverdue() ? 'danger' : null)->weight(fn (Candidate $c) => $next($c)?->isOverdue() ? 'bold' : null),
                TextColumn::make('mentor.name')->label('Mentor')->placeholder('Not assigned')->toggleable(),
                TextColumn::make('employer')->placeholder('—')->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('last_activity_at')->label('Last activity')->since()->sortable()->toggleable(),
                TextColumn::make('next_review_on')->label('Next review')->date('j M Y')->sortable()->placeholder('—')->toggleable(),
                TextColumn::make('status')->badge()->color(fn ($state) => $state === 'open' ? 'success' : 'gray')->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                SelectFilter::make('queue')->label('Exception or queue')->options(collect(static::queues())->map(fn ($q) => $q[0]))
                    ->query(fn (Builder $query, array $data) => filled($data['value'] ?? null) && isset(static::queues()[$data['value']]) ? static::queues()[$data['value']][1]($query) : $query),
                SelectFilter::make('cohort_id')->label('Cohort')->relationship('cohort', 'name'),
                SelectFilter::make('stream')->label('Stream')->options(['CM' => 'CM', 'CPM' => 'CPM', 'unverified' => 'Not yet verified'])
                    ->query(fn (Builder $query, array $data) => match ($data['value'] ?? null) {
                        null, '' => $query, 'unverified' => $query->whereNull('stream'), default => $query->where('stream', $data['value'])
                    }),
                SelectFilter::make('council_status')->label('Registration status')->options(fn () => Route::ordered()->pluck('council_status', 'council_status')->all() + ['unverified' => 'Not yet verified'])
                    ->query(fn (Builder $query, array $data) => match ($data['value'] ?? null) {
                        null, '' => $query, 'unverified' => $query->whereNull('council_status'), default => $query->where('council_status', $data['value'])
                    }),
                SelectFilter::make('stage_id')->label('Stage')->relationship('stage', 'title'),
                SelectFilter::make('mentor_id')->label('Mentor')->relationship('mentor', 'name')->searchable(),
                Filter::make('employer')->schema([TextInput::make('employer')->label('Employer contains')])
                    ->query(fn (Builder $query, array $data) => filled($data['employer'] ?? null) ? $query->where('employer', 'like', '%'.$data['employer'].'%') : $query)
                    ->indicateUsing(fn (array $data) => filled($data['employer'] ?? null) ? 'Employer: '.$data['employer'] : null),
                SelectFilter::make('status')->options(['open' => 'Open', 'closed' => 'Closed'])->default('open'),
            ])
            ->filtersFormColumns(3)
            ->recordUrl(fn (Candidate $c) => static::getUrl('view', ['record' => $c]))
            ->recordActions([ViewAction::make(), EditAction::make()]);
    }

    public static function getRelations(): array
    {
        return [
            RelationManagers\ActionsRelationManager::class,
            RelationManagers\SubmissionsRelationManager::class,
            RelationManagers\EvidenceRelationManager::class,
            RelationManagers\IdpsRelationManager::class,
            RelationManagers\CouncilRecordsRelationManager::class,
            RelationManagers\MeetingsRelationManager::class,
            RelationManagers\EventsRelationManager::class,
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListCandidates::route('/'),
            'view' => ViewCandidate::route('/{record}'),
            'edit' => EditCandidate::route('/{record}/edit'),
        ];
    }
}
