<?php

namespace App\Filament\Resources\Courses;

use App\Filament\Concerns\UsesIdInRecordUrls;
use App\Filament\Resources\Courses\Pages\CourseBuilder;
use App\Filament\Resources\Courses\Pages\CreateCourse;
use App\Filament\Resources\Courses\Pages\EditCourse;
use App\Filament\Resources\Courses\Pages\ListCourses;
use App\Filament\Resources\Courses\RelationManagers\EnrolmentsRelationManager;
use App\Filament\Resources\Courses\RelationManagers\LiveSessionsRelationManager;
use App\Filament\Support\Fields;
use App\Models\CertificateTemplate;
use App\Models\Course;
use App\Models\FormDefinition;
use App\Services\Bunny\VideoLibrary;
use App\Services\ProgrammeSessions;
use App\Support\Money;
use App\Support\Vat;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Actions\BulkAction;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Actions\ReplicateAction;
use Filament\Actions\RestoreBulkAction;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\RichEditor;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TagsInput;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Tabs;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Schemas\Components\Text;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\ImageColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\ToggleColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TrashedFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\SoftDeletingScope;
use Illuminate\Support\Str;

class CourseResource extends Resource
{
    use UsesIdInRecordUrls;

    protected static ?string $model = Course::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedAcademicCap;

    protected static string|\UnitEnum|null $navigationGroup = 'Learning';

    protected static ?string $navigationLabel = 'Programmes';

    protected static ?string $modelLabel = 'programme';

    protected static ?int $navigationSort = 1;

    protected static ?string $recordTitleAttribute = 'title';

    public const GALLERY_TYPES = ['image' => 'Image', 'video_link' => 'Video link', 'video_file' => 'Video upload'];

    public static function getGloballySearchableAttributes(): array
    {
        return ['title', 'slug', 'summary'];
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Tabs::make('Programme')->persistTabInQueryString()->columnSpanFull()->tabs([
                Tab::make('Programme')->icon(Heroicon::OutlinedDocumentText)->columns(3)->schema([
                    Grid::make(1)->columnSpan(2)->schema([
                        Fields::title(),
                        Fields::slug('courses'),
                        Textarea::make('summary')->rows(3)->maxLength(500)->helperText('Shown on programme cards and at the top of the programme page.'),
                        Fields::richBody('description', 'Full description'),
                        Repeater::make('learning_outcomes')->label('What you will learn')->simple(TextInput::make('value')->required())->reorderable()->addActionLabel('Add outcome')->defaultItems(0),
                        Repeater::make('includes')->label('This programme includes')->simple(TextInput::make('value')->required())->reorderable()->addActionLabel('Add item')->defaultItems(0)
                            ->helperText('e.g. "2 hours of on-demand video", "Downloadable templates", "Certificate of completion".'),
                        Repeater::make('cpd_details')->label('CPD validation')->schema([
                            TextInput::make('label')->required()->maxLength(120)->placeholder('e.g. Re-Validation Number'),
                            TextInput::make('value')->required()->maxLength(300),
                            Toggle::make('on_certificate')->label('On certificate')->inline(false),
                        ])->columns(3)->reorderable()->defaultItems(0)->addActionLabel('Add a row')->collapsible()
                            ->itemLabel(fn (array $state) => trim(($state['label'] ?? '').': '.($state['value'] ?? ''), ': '))
                            ->helperText('Shown as a table on the programme page. Rows marked "On certificate" are printed on certificates that use the "CPD validation details" item. To change a row on many programmes at once, use "Set a CPD detail" in the Courses list.'),
                    ]),
                    Grid::make(1)->columnSpan(1)->schema([
                        Section::make('Publish')->schema([
                            Fields::status()->rule(fn (Get $get) => function (string $attribute, $value, \Closure $fail) use ($get) {
                                // a bundle cannot be sold while one of its programmes cannot be opened
                                if ($value === 'published' && $get('format') === 'bundle') {
                                    $drafts = Course::whereIn('id', collect($get('bundle_items'))->pluck('course_id')->filter())->where('status', '!=', 'published')->pluck('title');
                                    if ($drafts->isNotEmpty()) {
                                        $fail('Publish its programmes first: '.$drafts->implode(', ').'.');
                                    }
                                }
                            }),
                            Fields::publishedAt(),
                            Toggle::make('is_featured')->label('Feature on home page'),
                            TextInput::make('sort')->label('Position')->numeric()->helperText('Lower numbers show first. Easier: drag the courses in the list with "Change the order".'),
                        ]),
                        Section::make('Details')->schema([
                            Select::make('category_id')->label('Category')->relationship('category', 'name')->searchable()->preload()->createOptionForm([TextInput::make('name')->required(), TextInput::make('slug')->required()]),
                            Select::make('format')->options(Course::FORMATS)->required()->default('online')->native(false)->live(),
                            Select::make('facilitator_id')->label('Facilitator')->relationship('facilitator', 'name')->searchable()->preload(),
                            TextInput::make('cpd_credits')->label('CPD credits')->numeric()->step('0.5')->minValue(0),
                            TextInput::make('cpd_activity_code')->label('CPD activity code')->maxLength(120)->helperText('Shown next to the topic on bundle certificates, e.g. SACPCMP/CPD/19/029/RV.'),
                            TextInput::make('duration_label')->label('Duration label')->placeholder('e.g. 3 hours · 6 lessons'),
                        ]),
                        Section::make('Featured image or video')->schema([
                            Fields::image('featured_image', 'Featured image', 'courses')
                                ->helperText('Shown on programme cards and on the programme page. With a video below, it becomes the video\'s cover picture.'),
                            Fields::videoUrl('featured_video_url', 'Featured video link (optional)'),
                            Fields::videoUpload('featured_video_url'),
                            Fields::videoFile('featured_video_file', 'Or upload a featured video', 'courses/videos'),
                        ]),
                    ]),
                ]),
                Tab::make('Gallery')->icon(Heroicon::OutlinedPhoto)->badge(fn (Get $get) => count($get('gallery') ?? []) ?: null)->schema([
                    Section::make('Gallery')->description('Add images or videos here and the programme page shows a slider, starting with the featured image or video. Drag to change the order.')
                        ->headerActions([static::addImagesAction()])
                        ->schema([static::gallery()]),
                ]),
                Tab::make('Access & pricing')->icon(Heroicon::OutlinedBanknotes)->columns(2)->schema([
                    Select::make('access_mode')->options(Course::ACCESS_MODES)->required()->default('buy')->native(false)->live()
                        ->helperText('Open = anyone, even logged out. Free = login required. Closed = only via admin, groups or bundles.'),
                    TextInput::make('access_days')->label('Access expires after (days)')->numeric()->minValue(1)->helperText('Leave blank for lifetime access.'),
                    Fields::money('price_cents', 'Price')->visible(fn (Get $get) => in_array($get('access_mode'), ['buy', 'recurring'])),
                    Select::make('vat_mode')->label('VAT')->placeholder(fn () => 'Website setting: '.Vat::MODES[Vat::global()])
                        ->options(Vat::MODES)->native(false)->visible(fn (Get $get) => in_array($get('access_mode'), ['buy', 'recurring']))
                        ->helperText('Leave empty to follow Settings, Payments. A choice here wins for this programme.'),
                    Fields::money('member_price_cents', 'ACPM member price')->visible(fn (Get $get) => in_array($get('access_mode'), ['buy', 'recurring']))->helperText('Members see this price automatically.'),
                    Fields::money('sale_price_cents', 'Sale price')->visible(fn (Get $get) => in_array($get('access_mode'), ['buy', 'recurring'])),
                    Select::make('recurring_interval')->options(['month' => 'Monthly', 'year' => 'Yearly'])->visible(fn (Get $get) => $get('access_mode') === 'recurring'),
                    Select::make('enrol_form_id')->label('Form to fill in first')->relationship('enrolForm', 'name', fn (Builder $query) => $query->where('is_active', true))->preload()->searchable()->placeholder('None')->columnSpanFull()
                        ->helperText('Learners complete this form before they enrol or pay, e.g. the CPD registration form. Forms set to "fill in once" are asked for only the first time.'),
                    Select::make('prerequisites')->relationship('prerequisites', 'title', fn (Builder $query, $record) => $query->when($record, fn ($query) => $query->whereKeyNot($record->id)))
                        ->multiple()->preload()->searchable()->columnSpanFull()->helperText('Learners must complete these programmes first.'),
                    Repeater::make('bundle_items')->label('Programmes in this bundle')->columnSpanFull()->columns(2)->reorderable()->defaultItems(0)->addActionLabel('Add a programme')
                        ->schema([
                            Select::make('course_id')->label('Programme')->required()->searchable()->distinct()
                                ->options(fn (?Course $record) => Course::where('format', '!=', 'bundle')->when($record, fn ($query) => $query->whereKeyNot($record->id))->orderBy('title')->get()
                                    ->mapWithKeys(fn (Course $c) => [$c->id => $c->title.($c->status === 'published' ? '' : ' (draft)')])),
                            TextInput::make('label')->label('Topic on the bundle certificate')->maxLength(300)->placeholder('Leave empty to use the programme\'s summary'),
                        ])
                        ->afterStateHydrated(fn (Repeater $component, ?Course $record) => $component->state($record ? $record->bundledCourses->map(fn ($c) => ['course_id' => $c->id, 'label' => $c->pivot->label])->all() : []))
                        ->dehydrated(false)
                        // the order here is the order of the series and of the certificate
                        ->saveRelationshipsUsing(fn (Course $record, $state) => $record->bundledCourses()->sync(collect($state)->values()->filter(fn ($r) => ! empty($r['course_id']))
                            ->mapWithKeys(fn ($r, $i) => [(int) $r['course_id'] => ['sort' => $i + 1, 'label' => filled($r['label'] ?? null) ? $r['label'] : null]])->all()))
                        ->visible(fn (Get $get) => $get('format') === 'bundle')->helperText('Buying the bundle enrols the learner into each programme. When all are completed, the bundle certificate lists their topics.'),
                ]),
                Tab::make('Progression')->icon(Heroicon::OutlinedArrowTrendingUp)->schema([
                    Toggle::make('linear_progression')->label('Linear progression')->helperText('Learners must complete each step in order. Turn off for free-form navigation.')->default(true),
                    Text::make('Drip-feed, video progression, timers and assignments are set per lesson in the Curriculum builder.'),
                ]),
                Tab::make('Certificate')->icon(Heroicon::OutlinedTrophy)->schema([
                    Toggle::make('certificate_enabled')->label('Issue a certificate on completion')->default(true)->live(),
                    Select::make('certificate_template_id')->label('Certificate template')->relationship('certificateTemplate', 'name')->preload()
                        ->visible(fn (Get $get) => $get('certificate_enabled'))->helperText('Leave blank to use the default template.'),
                ]),
                Tab::make('Sessions')->icon(Heroicon::OutlinedCalendarDays)->schema(self::sessionSettings()),
                Tab::make('SEO')->icon(Heroicon::OutlinedMagnifyingGlass)->schema([
                    TextInput::make('seo_title')->label('SEO title')->maxLength(70),
                    Textarea::make('seo_description')->label('Meta description')->maxLength(170)->rows(2),
                    Fields::image('og_image', 'Social share image', 'og'),
                ]),
            ]),
        ]);
    }

    public static function gallery(): Repeater
    {
        $type = fn (Get $get) => $get('type') ?? 'image';

        return Repeater::make('gallery')->hiddenLabel()->schema([
            Select::make('type')->options(static::GALLERY_TYPES)->default('image')->required()->native(false)->selectablePlaceholder(false)->live(),
            TextInput::make('caption')->maxLength(200)->helperText('Optional. Shown under the slide.'),
            Fields::videoUrl('video_url')->required(fn (Get $get) => $type($get) === 'video_link')->visible(fn (Get $get) => $type($get) === 'video_link')->columnSpanFull(),
            Fields::videoUpload('video_url')->visible(fn (Get $get) => VideoLibrary::ready() && $type($get) === 'video_link'),
            Fields::videoFile('video_file', 'Video file', 'courses/videos')->required(fn (Get $get) => $type($get) === 'video_file')->visible(fn (Get $get) => $type($get) === 'video_file')->columnSpanFull(),
            Fields::image('image', 'Image', 'courses/gallery')->label(fn (Get $get) => $type($get) === 'image' ? 'Image' : 'Cover picture (optional)')
                ->required(fn (Get $get) => $type($get) === 'image')->columnSpanFull(),
        ])->columns(2)->defaultItems(0)->reorderable()->collapsible()->addActionLabel('Add image or video')
            ->itemLabel(fn (array $state) => ($state['caption'] ?? null) ?: static::GALLERY_TYPES[$state['type'] ?? 'image']);
    }

    /** Adds one gallery item per picture, so a whole event can be uploaded in one go. */
    protected static function addImagesAction(): Action
    {
        return Action::make('addImages')->label('Add several images')->icon(Heroicon::OutlinedPhoto)->modalSubmitActionLabel('Add to gallery')
            ->schema([Fields::image('images', 'Images', 'courses/gallery')->multiple()->maxFiles(20)->required()])
            ->action(function (array $data, Get $get, Set $set) {
                $items = $get('gallery') ?? [];
                foreach ($data['images'] as $path) {
                    $items[(string) Str::uuid()] = ['type' => 'image', 'caption' => null, 'video_url' => null, 'video_file' => [], 'image' => [(string) Str::uuid() => $path]];
                }
                $set('gallery', $items);
            });
    }

    /** Changes, adds or removes one row of a CPD validation table. Rows are matched by their label, ignoring case. */
    public static function setDetail(array $rows, array $data, string $topic): array
    {
        $rows = array_values($rows);
        $same = fn ($r) => mb_strtolower(trim((string) ($r['label'] ?? ''))) === mb_strtolower(trim((string) $data['label']));
        if (! empty($data['remove'])) {
            return array_values(array_filter($rows, fn ($r) => ! $same($r)));
        }
        $row = ['label' => trim($data['label']), 'value' => str_replace('{topic}', $topic, (string) $data['value']), 'on_certificate' => (bool) ($data['on_certificate'] ?? false)];
        foreach ($rows as $i => $r) {
            if ($same($r)) {
                $rows[$i] = $row;

                return $rows;
            }
        }
        $after = mb_strtolower(trim((string) ($data['after'] ?? '')));
        foreach ($rows as $i => $r) {
            if ($after !== '' && mb_strtolower(trim((string) ($r['label'] ?? ''))) === $after) {
                array_splice($rows, $i + 1, 0, [$row]);

                return $rows;
            }
        }
        $rows[] = $row;

        return $rows;
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with('category')->withCount(['enrolments', 'lessons']))
            ->defaultSort('sort')
            ->reorderable('sort')
            ->reorderRecordsTriggerAction(fn (Action $action, bool $isReordering) => $action->button()->label($isReordering ? 'Done' : 'Change the order')->icon($isReordering ? Heroicon::OutlinedCheck : Heroicon::OutlinedArrowsUpDown))
            ->columns([
                ImageColumn::make('featured_image')->label('')->disk('public')->imageWidth(72)->imageHeight(44),
                TextColumn::make('title')->searchable()->sortable()->weight('semibold')->wrap()->width('30%')
                    ->description(fn (Course $r) => $r->category?->name),
                TextColumn::make('format')->badge()->formatStateUsing(fn ($state) => Course::FORMATS[$state] ?? $state)->color('gray'),
                TextColumn::make('access_mode')->label('Access')->formatStateUsing(fn ($state, Course $r) => $r->isFree() ? 'Free' : Money::format($r->price_cents ?? 0))->sortable(),
                TextColumn::make('cpd_credits')->label('CPD')->numeric(1)->sortable()->alignCenter(),
                TextColumn::make('lessons_count')->label('Lessons')->alignCenter(),
                TextColumn::make('enrolments_count')->label('Learners')->sortable()->alignCenter(),
                TextColumn::make('status')->badge()->color(fn ($state) => match ($state) {
                    'published' => 'success', 'draft' => 'gray', default => 'warning'
                }),
                ToggleColumn::make('is_featured')->label('Featured'),
                TextColumn::make('updated_at')->since()->sortable()->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                SelectFilter::make('category')->relationship('category', 'name'),
                SelectFilter::make('format')->options(Course::FORMATS),
                SelectFilter::make('status')->options(['draft' => 'Draft', 'published' => 'Published', 'private' => 'Private']),
                SelectFilter::make('access_mode')->options(Course::ACCESS_MODES),
                TrashedFilter::make(),
            ])
            ->recordActions([
                Action::make('builder')->label('Curriculum')->icon(Heroicon::OutlinedQueueList)->color('warning')
                    ->url(fn (Course $r) => static::getUrl('builder', ['record' => $r])),
                EditAction::make(),
                ActionGroup::make([
                    Action::make('view')->label('View on site')->icon(Heroicon::OutlinedArrowTopRightOnSquare)->url(fn (Course $r) => route('courses.show', $r), shouldOpenInNewTab: true),
                    ReplicateAction::make()->label('Duplicate')->excludeAttributes(['enrolments_count', 'lessons_count'])
                        ->mutateRecordDataUsing(function (array $data) {
                            $data['title'] .= ' (copy)';
                            $data['slug'] = Str::slug($data['title']).'-'.Str::lower(Str::random(4));
                            $data['status'] = 'draft';
                            $data['wp_course_id'] = null;

                            return $data;
                        })
                        ->after(fn (Course $replica, Course $record) => static::cloneCurriculum($record, $replica)),
                    DeleteAction::make(),
                ]),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    BulkAction::make('publish')->icon(Heroicon::OutlinedEye)->action(fn (Collection $records) => $records->each->update(['status' => 'published', 'published_at' => now()]))->deselectRecordsAfterCompletion(),
                    BulkAction::make('unpublish')->label('Move to draft')->icon(Heroicon::OutlinedEyeSlash)->action(fn (Collection $records) => $records->each->update(['status' => 'draft']))->deselectRecordsAfterCompletion(),
                    BulkAction::make('cpdDetail')->label('Set a CPD detail')->icon(Heroicon::OutlinedTableCells)
                        ->modalDescription('Adds or changes one row of the CPD validation table on every selected programme, e.g. the date of the initial validation. {topic} is replaced by each programme\'s summary. Certificates already issued for these programmes are made again when next opened.')
                        ->schema([
                            TextInput::make('label')->required()->maxLength(120)->placeholder('Date of Initial Validation'),
                            Toggle::make('remove')->label('Remove this row instead')->live(),
                            TextInput::make('value')->required(fn (Get $get) => ! $get('remove'))->hidden(fn (Get $get) => $get('remove'))->maxLength(300)->placeholder('e.g. 12 March 2019'),
                            TextInput::make('after')->label('If it is new, place it after the row')->placeholder('Initial Validation Number')->hidden(fn (Get $get) => $get('remove')),
                            Toggle::make('on_certificate')->label('Show on certificates')->hidden(fn (Get $get) => $get('remove')),
                        ])
                        ->action(function (Collection $records, array $data) {
                            foreach ($records as $course) {
                                $course->update(['cpd_details' => self::setDetail((array) $course->cpd_details, $data, (string) ($course->summary ?: $course->title))]);
                                $course->certificates()->update(['pdf_path' => null]);
                            }
                            Notification::make()->title('Updated '.$records->count().' '.str('programme')->plural($records->count()))->success()->send();
                        })->deselectRecordsAfterCompletion(),
                    DeleteBulkAction::make(),
                    RestoreBulkAction::make(),
                ]),
            ]);
    }

    /** Deep-copy sections, lessons, topics, quizzes, questions and answers. */
    public static function cloneCurriculum(Course $from, Course $to): void
    {
        $sectionMap = [];
        foreach ($from->sections as $s) {
            $sectionMap[$s->id] = $to->sections()->create($s->only('title', 'sort'))->id;
        }
        $lessonMap = [];
        foreach ($from->lessons()->with('topics')->get() as $l) {
            $new = $l->replicate(['wp_post_id']);
            $new->course_id = $to->id;
            $new->section_id = $l->section_id ? ($sectionMap[$l->section_id] ?? null) : null;
            $new->save();
            $lessonMap[$l->id] = $new->id;
            foreach ($l->topics as $t) {
                $nt = $t->replicate(['wp_post_id']);
                $nt->lesson_id = $new->id;
                $nt->save();
            }
        }
        foreach ($from->quizzes()->with('questions.answers')->get() as $q) {
            $nq = $q->replicate(['wp_post_id']);
            $nq->course_id = $to->id;
            $nq->section_id = $q->section_id ? ($sectionMap[$q->section_id] ?? null) : null;
            $nq->lesson_id = $q->lesson_id ? ($lessonMap[$q->lesson_id] ?? null) : null;
            $nq->save();
            foreach ($q->questions as $question) {
                $nqq = $question->replicate();
                $nqq->quiz_id = $nq->id;
                $nqq->save();
                foreach ($question->answers as $a) {
                    $na = $a->replicate();
                    $na->question_id = $nqq->id;
                    $na->save();
                }
            }
        }
    }

    /** How a programme of scheduled sessions works, such as the Candidate Mentorship Hour. Every rule is ACPM's to change. */
    private static function sessionSettings(): array
    {
        $on = fn (Get $get) => (bool) $get('session_settings.enabled');
        $grades = fn () => (array) setting('membership_grades', []);

        return [
            Text::make('For programmes made of scheduled sessions, such as the Candidate Mentorship Hour. Add the sessions themselves under Learning, Live sessions, or in the Live sessions list below.'),
            Toggle::make('session_settings.enabled')->label('This programme is a series of scheduled sessions')->live()
                ->helperText('Shows upcoming and past sessions on the programme page, with topics, presenters, join links and recordings.'),
            Section::make('Registration')->visible($on)->columns(2)->schema([
                Select::make('session_settings.registration')->label('How people register')->options(ProgrammeSessions::REGISTRATION)->default('once')->native(false)
                    ->helperText('Registering uses the "Access & pricing" tab, e.g. free. With "choose the sessions", people pick dates on the programme page.'),
                TextInput::make('session_settings.join_minutes_before')->label('Join link opens (minutes before)')->numeric()->minValue(0)->maxValue(1440)->default(30),
            ]),
            Section::make('Recordings and slides of past sessions')->visible($on)->columns(2)->schema([
                Select::make('session_settings.recordings')->label('Who may watch them')->options(ProgrammeSessions::RECORDINGS)->default('members')->native(false)->live()
                    ->helperText('Recordings open only after the session date. Add them with "Recording and slides" on a session. Slides follow the view-only setting of each file.'),
                TagsInput::make('session_settings.recording_grades')->label('Only these membership grades')->placeholder('Add a grade')->suggestions($grades)
                    ->visible(fn (Get $get) => $get('session_settings.recordings') === 'members')
                    ->helperText('Leave empty for any active member. Type each grade exactly as it shows on the membership record.'),
                Toggle::make('session_settings.recordings_view_only')->label('Slides and files are view only (no downloads)')->default(true)
                    ->helperText('Best with PDF slides, which open page by page in the browser.'),
                Toggle::make('session_settings.recordings_for_candidates')->label('Also Structured Candidacy candidates who are not members')
                    ->visible(fn (Get $get) => $get('session_settings.recordings') === 'members'),
            ]),
            Section::make('Presenters')->visible($on)->columns(2)->schema([
                Select::make('session_settings.presenter_form_id')->label('Presenter application form')->native(false)->searchable()
                    ->options(fn () => FormDefinition::orderBy('name')->pluck('name', 'id'))
                    ->helperText('Who may apply is set on the form itself (Website, Forms, "Who may send it"). Chosen sessions are booked as "awaiting review".'),
                Toggle::make('session_settings.hold_on_apply')->label('An application holds the hour while ACPM reviews it')->default(true)->inline(false)
                    ->helperText('First come, first served. Turn off to hold hours only once ACPM confirms the presenter.'),
                Toggle::make('session_settings.show_presenters')->label('Show presenters on the programme page')->default(true)->inline(false)
                    ->helperText('Only presenters who agreed to their profile being shown.'),
                Toggle::make('session_settings.presenter_certificates')->label('Presenters receive a certificate')->default(true)->inline(false)->live(),
                TextInput::make('session_settings.presenter_cpd')->label('CPD credits on a presenter certificate')->numeric()->minValue(0)->step(0.5)->default(0)
                    ->visible(fn (Get $get) => (bool) $get('session_settings.presenter_certificates')),
                Select::make('session_settings.presenter_certificate_template_id')->label('Presenter certificate template')->native(false)
                    ->options(fn () => CertificateTemplate::orderBy('name')->pluck('name', 'id'))->placeholder('The default template')
                    ->visible(fn (Get $get) => (bool) $get('session_settings.presenter_certificates')),
                Textarea::make('session_settings.presenter_letter')->label('Contribution letter')->rows(10)->columnSpanFull()
                    ->default(ProgrammeSessions::LETTER)
                    ->helperText('Printed on ACPM letterhead from a presenter\'s row ("Contribution letter"). Use {name}, {programme}, {year}, {count} and {sessions} (the list of sessions they delivered that year).'),
                RichEditor::make('session_settings.presenter_intro')->label('Presenter information page')->columnSpanFull()
                    ->helperText('Shown on the presenter page with the requirements, the format and the topics still open.'),
            ]),
            Section::make('Structured Candidacy')->visible($on)->schema([
                Toggle::make('session_settings.candidacy_link')->label('Sessions with a candidacy track also show in candidates\' Learning tab')->default(true)
                    ->helperText('Attendance marked here counts on the candidate\'s case. Choose the track on each session.'),
            ]),
            Section::make('Reserve topics')->visible($on)->collapsed()->description('Topics without a date yet. Presenters can propose them when the form offers reserve topics.')->schema([
                Repeater::make('session_settings.reserve_topics')->hiddenLabel()->columns(3)->defaultItems(0)->collapsible()->reorderable()->addActionLabel('Add a reserve topic')
                    ->itemLabel(fn (array $state) => $state['topic_one'] ?? null)->schema([
                        TextInput::make('practice_area')->label('Practice area'),
                        TextInput::make('topic_one')->label('First hour topic')->required(),
                        TextInput::make('topic_two')->label('Second hour topic'),
                    ]),
            ]),
        ];
    }

    public static function getRelations(): array
    {
        return [
            EnrolmentsRelationManager::class,
            LiveSessionsRelationManager::class,
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListCourses::route('/'),
            'create' => CreateCourse::route('/create'),
            'edit' => EditCourse::route('/{record}/edit'),
            'builder' => CourseBuilder::route('/{record}/curriculum'),
        ];
    }

    public static function getRecordRouteBindingEloquentQuery(): Builder
    {
        return parent::getRecordRouteBindingEloquentQuery()->withoutGlobalScopes([SoftDeletingScope::class]);
    }

    public static function getRecordRouteKeyName(): ?string
    {
        return 'id';
    }
}
