<?php

namespace App\Filament\Resources\Pages;

use App\Support\VisualBuilder;
use App\Filament\Resources\Pages\Pages\CreatePage;
use App\Filament\Resources\Pages\Pages\EditPage;
use App\Filament\Resources\Pages\Pages\ListPages;
use App\Filament\Support\Fields;
use App\Filament\Support\RevisionsRelationManager;
use App\Models\Page;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Actions\ReplicateAction;
use Filament\Actions\RestoreAction;
use Filament\Forms\Components\CodeEditor;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Text;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TrashedFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\SoftDeletingScope;
use Illuminate\Support\HtmlString;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Role;

class PageResource extends Resource
{
    protected static ?string $model = Page::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedDocument;

    protected static string|\UnitEnum|null $navigationGroup = 'Website';

    protected static ?int $navigationSort = 1;

    protected static ?string $recordTitleAttribute = 'title';

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(3)->components([
            Grid::make(1)->columnSpan(2)->schema([
                Section::make()->schema([
                    Fields::title(),
                    TextInput::make('slug')->required()->rule('regex:/^[a-z0-9\-]+$/')->helperText('Use “home” for the home page.'),
                    Radio::make('layout')->label('Editor')->options([
                        'builder' => 'Visual page builder (drag & drop)',
                        'rich' => 'Simple rich-text page',
                    ])->default('builder')->inline()->live(),
                    Text::make(fn (?Page $record) => new HtmlString($record
                        ? '<a href="'.VisualBuilder::urlFor('page', $record->id).'" style="display:inline-flex;gap:8px;align-items:center;background:#012D6B;color:#fff;padding:12px 18px;font-weight:600">✦ Open the visual builder</a>'
                        : 'Save the page first, then design it in the visual builder.'))
                        ->visible(fn (Get $get) => $get('layout') === 'builder'),
                    Fields::richBody()->visible(fn (Get $get) => $get('layout') === 'rich'),
                ]),
                Section::make('Custom CSS')->icon(Heroicon::OutlinedCodeBracket)->collapsible()->collapsed()->schema([
                    CodeEditor::make('custom_css')->hiddenLabel()->language(CodeEditor\Enums\Language::Css),
                ]),
                Fields::seo(),
            ]),
            Grid::make(1)->columnSpan(1)->schema([
                Section::make('Publish')->schema([
                    Fields::status(),
                    Fields::publishedAt(),
                    Select::make('parent_id')->label('Parent page')->relationship('parent', 'title', fn (Builder $query, ?Page $record) => $query->when($record, fn ($query) => $query->whereKeyNot($record->id)))->searchable()->preload(),
                    Select::make('template_id')->label('Template')->relationship('template', 'name', fn ($query) => $query->where('type', 'page'))->placeholder('Default'),
                    TextInput::make('sort')->numeric()->default(0),
                ]),
                Section::make('Visibility')->icon(Heroicon::OutlinedEye)->schema([
                    Select::make('visibility.audience')->label('Who can see this page')->options(['all' => 'Everyone', 'auth' => 'Logged-in users only', 'guests' => 'Logged-out visitors only'])->default('all'),
                    Select::make('visibility.roles')->label('Restrict to roles')->multiple()->options(fn () => Role::pluck('name', 'name')),
                    Toggle::make('noindex')->label('Hide from search engines'),
                ]),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn ($query) => $query->with(['parent', 'author']))
            ->defaultSort('sort')
            ->columns([
                TextColumn::make('title')->searchable()->sortable()->weight('semibold')->description(fn (Page $r) => $r->path),
                TextColumn::make('layout')->badge()->formatStateUsing(fn ($state) => $state === 'builder' ? 'Visual builder' : 'Rich text')->color(fn ($state) => $state === 'builder' ? 'warning' : 'gray'),
                TextColumn::make('status')->badge()->color(fn ($state) => $state === 'published' ? 'success' : 'gray'),
                TextColumn::make('author.name')->label('Author')->toggleable(),
                TextColumn::make('updated_at')->since()->sortable(),
            ])
            ->filters([SelectFilter::make('status')->options(['draft' => 'Draft', 'published' => 'Published', 'private' => 'Private']), TrashedFilter::make()])
            ->recordActions([
                Action::make('build')->label('Design')->icon(Heroicon::OutlinedPaintBrush)->color('warning')
                    ->visible(fn (Page $r) => $r->layout === 'builder')
                    ->url(fn (Page $r) => VisualBuilder::urlFor('page', $r->id)),
                EditAction::make(),
                ActionGroup::make([
                    Action::make('view')->label('View page')->icon(Heroicon::OutlinedArrowTopRightOnSquare)->url(fn (Page $r) => $r->url, shouldOpenInNewTab: true),
                    ReplicateAction::make()->label('Duplicate')->mutateRecordDataUsing(fn (array $d) => ['title' => $d['title'].' (copy)', 'slug' => $d['slug'].'-copy-'.Str::lower(Str::random(3)), 'status' => 'draft'] + $d),
                    DeleteAction::make(),
                    RestoreAction::make(),
                ]),
            ]);
    }

    public static function getRelations(): array
    {
        return [RevisionsRelationManager::class];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListPages::route('/'),
            'create' => CreatePage::route('/create'),
            'edit' => EditPage::route('/{record}/edit'),
        ];
    }

    public static function getRecordRouteBindingEloquentQuery(): Builder
    {
        return parent::getRecordRouteBindingEloquentQuery()->withoutGlobalScopes([SoftDeletingScope::class]);
    }
}
