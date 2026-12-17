<?php

namespace App\Filament\Resources\Lessons;

use App\Filament\Concerns\UsesIdInRecordUrls;
use App\Filament\Resources\Lessons\Pages\CreateLesson;
use App\Filament\Resources\Lessons\Pages\EditLesson;
use App\Filament\Resources\Lessons\Pages\ListLessons;
use App\Filament\Resources\Lessons\RelationManagers\TopicsRelationManager;
use App\Filament\Support\Fields;
use App\Models\CourseSection;
use App\Models\Lesson;
use App\Services\MaterialPages;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Http\UploadedFile;

class LessonResource extends Resource
{
    use UsesIdInRecordUrls;

    protected static ?string $model = Lesson::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedPlayCircle;

    protected static string|\UnitEnum|null $navigationGroup = 'Learning';

    protected static ?int $navigationSort = 2;

    protected static ?string $recordTitleAttribute = 'title';

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(3)->components([
            Grid::make(1)->columnSpan(2)->schema([
                Section::make('Lesson')->schema([
                    Fields::title(),
                    TextInput::make('slug')->required()->rule('alpha_dash'),
                    Fields::richBody('body', 'Lesson content'),
                ]),
                Section::make('Video')->icon(Heroicon::OutlinedVideoCamera)->columns(2)->schema(static::videoFields()),
                static::materialsSection(),
                Section::make('Transcript')->icon(Heroicon::OutlinedChatBubbleBottomCenterText)->collapsible()->collapsed()
                    ->schema([Textarea::make('transcript')->rows(10)->hiddenLabel()->helperText('Shown in the Transcript tab and searchable by learners.')]),
            ]),
            Grid::make(1)->columnSpan(1)->schema([
                Section::make('Placement')->schema([
                    Select::make('course_id')->relationship('course', 'title')->required()->searchable()->preload()->live(),
                    Select::make('section_id')->label('Section')->options(fn (Get $get) => CourseSection::where('course_id', $get('course_id'))->orderBy('sort')->pluck('title', 'id'))->placeholder('Unsectioned'),
                    TextInput::make('duration_label')->placeholder('e.g. 12 min'),
                    Toggle::make('is_preview')->label('Free preview')->helperText('Visitors can view this lesson without enrolling.'),
                ]),
                Section::make('Completion rules')->icon(Heroicon::OutlinedLockClosed)->schema([
                    TextInput::make('timer_seconds')->label('Minimum time on lesson')->numeric()->minValue(0)->suffix('seconds')->helperText('“Mark complete” unlocks after this countdown.'),
                    Select::make('drip_type')->label('Drip-feed')->options(['none' => 'Available immediately', 'days' => 'X days after enrolment', 'date' => 'On a specific date'])->default('none')->selectablePlaceholder(false)->required()->live(),
                    TextInput::make('drip_value')->label('Days after enrolment')->numeric()->minValue(0)->visible(fn (Get $get) => $get('drip_type') === 'days'),
                    DatePicker::make('drip_value')->label('Available from')->visible(fn (Get $get) => $get('drip_type') === 'date')->native(false),
                ]),
                Section::make('Assignment')->icon(Heroicon::OutlinedDocumentArrowUp)->schema([
                    Toggle::make('assignment_enabled')->label('Require an assignment upload')->live(),
                    Toggle::make('assignment_auto_approve')->label('Auto-approve uploads')->visible(fn (Get $get) => $get('assignment_enabled')),
                    TextInput::make('assignment_points')->label('Points available')->numeric()->visible(fn (Get $get) => $get('assignment_enabled')),
                ]),
            ]),
        ]);
    }

    public static function videoFields(): array
    {
        return [
            TextInput::make('video_url')->label('Video URL')->url()->columnSpanFull()
                ->helperText('YouTube, Vimeo, Bunny Stream or a direct .mp4 link. Progress is tracked automatically.'),
            Fields::videoUpload('video_url'),
            TextInput::make('video_duration_seconds')->label('Duration (seconds)')->numeric()->helperText('Used to verify learners really watched.'),
            Toggle::make('video_completion_required')->label('Must watch to the end')->inline(false),
        ];
    }

    /** Materials block; its title follows what learners may do with the files. */
    public static function materialsSection(): Section
    {
        $mode = function (Get $get): string {
            $items = collect($get('materials') ?? []);
            $viewOnly = $items->filter(fn ($m) => MaterialPages::isViewOnly((array) $m))->count();

            return $viewOnly === 0 ? 'download' : ($viewOnly === $items->count() ? 'view' : 'mixed');
        };
        $setAll = fn (bool $on) => function (Get $get, Set $set) use ($on) {
            $set('materials', collect($get('materials') ?? [])->map(fn ($m) => ['view_only' => $on] + (array) $m)->all());
        };

        return Section::make(fn (Get $get) => ['download' => 'Downloadable materials', 'view' => 'View online only materials', 'mixed' => 'Lesson materials'][$mode($get)])
            ->icon(Heroicon::OutlinedPaperClip)
            ->description(fn (Get $get) => [
                'download' => 'Stored privately. Learners download through expiring links; PDFs are stamped with their name.',
                'view' => 'Learners read these on the site as a flipbook. There is no download, and every page shows their name.',
                'mixed' => 'Some files can be downloaded. Those set to “View online only” open as a flipbook with no download.',
            ][$mode($get)])
            ->headerActions([
                Action::make('allViewOnly')->label('Make all view online only')->icon(Heroicon::OutlinedEye)->link()
                    ->visible(fn (Get $get) => filled($get('materials')) && $mode($get) !== 'view')->action($setAll(true)),
                Action::make('allDownload')->label('Allow download for all')->icon(Heroicon::OutlinedArrowDownTray)->link()
                    ->visible(fn (Get $get) => $mode($get) === 'view')->action($setAll(false)),
            ])
            ->schema([static::materials()]);
    }

    /** Where a view-only file is in its preparation, shown under the switch. */
    protected static function viewOnlyStatus(Get $get): string
    {
        $path = collect((array) $get('path'))->first();
        if (! $get('view_only')) {
            return 'Off: learners can download this file.';
        }
        $meta = is_string($path) ? app(MaterialPages::class)->meta($path) : ['status' => 'pending'];

        return match ($meta['status']) {
            'ready' => 'On: ready to view, '.$meta['pages'].' '.str('page')->plural($meta['pages']).'.',
            'failed' => 'This file could not be prepared. Save it as a PDF and upload that instead.',
            default => 'On: after you save, the pages are prepared in this browser. Keep the admin panel open until it finishes.',
        };
    }

    public static function materials(): Repeater
    {
        return Repeater::make('materials')->hiddenLabel()->schema([
            TextInput::make('name')->label('Display name')->required(),
            FileUpload::make('path')->label('File')->disk('local')->directory('materials')->required()->maxSize(51200)
                ->helperText('For view online only, a PDF keeps the layout exact. In PowerPoint, Word or Excel: File > Save As > PDF.')
                ->acceptedFileTypes(['application/pdf', 'application/msword', 'application/vnd.openxmlformats-officedocument.wordprocessingml.document', 'application/vnd.ms-excel', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', 'application/vnd.ms-powerpoint', 'application/vnd.openxmlformats-officedocument.presentationml.presentation', 'application/zip', 'text/csv', 'image/*']),
            Toggle::make('view_only')->label('View online only (no download)')->live()->columnSpanFull()
                ->helperText(fn (Get $get) => static::viewOnlyStatus($get))
                ->rule(fn (Get $get) => function (string $attribute, $value, \Closure $fail) use ($get) {
                    $file = collect((array) $get('path'))->first();
                    $name = $file instanceof UploadedFile ? $file->getClientOriginalName() : (string) $file;
                    if ($value && $name !== '' && ! MaterialPages::viewable($name)) {
                        $fail('This type of file cannot be shown online. Save it as a PDF (or .pptx, .docx, .xlsx) and upload that, or switch this off.');
                    }
                }),
        ])->columns(2)->defaultItems(0)->reorderable()->addActionLabel('Add material')->itemLabel(fn (array $state) => $state['name'] ?? null);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn ($query) => $query->with(['course', 'section'])->withCount('topics'))
            ->defaultSort('sort')
            ->columns([
                TextColumn::make('title')->searchable()->weight('semibold')->wrap()->description(fn (Lesson $r) => $r->section?->title),
                TextColumn::make('course.title')->label('Programme')->searchable()->wrap()->sortable(),
                IconColumn::make('video_url')->label('Video')->icon(fn ($state) => $state ? 'heroicon-o-play-circle' : null)->color('primary'),
                TextColumn::make('topics_count')->label('Topics')->alignCenter(),
                IconColumn::make('is_preview')->label('Preview')->boolean(),
                IconColumn::make('assignment_enabled')->label('Assignment')->boolean()->toggleable(),
                TextColumn::make('drip_type')->label('Drip')->placeholder('—')->toggleable(),
            ])
            ->filters([SelectFilter::make('course')->relationship('course', 'title')->searchable()->preload()])
            ->recordActions([EditAction::make()]);
    }

    public static function getRelations(): array
    {
        return [TopicsRelationManager::class];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListLessons::route('/'),
            'create' => CreateLesson::route('/create'),
            'edit' => EditLesson::route('/{record}/edit'),
        ];
    }

    public static function getRecordRouteKeyName(): ?string
    {
        return 'id';
    }
}
