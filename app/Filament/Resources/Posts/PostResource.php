<?php

namespace App\Filament\Resources\Posts;

use App\Filament\Concerns\UsesIdInRecordUrls;
use App\Filament\Resources\Posts\Pages\CreatePost;
use App\Filament\Resources\Posts\Pages\EditPost;
use App\Filament\Resources\Posts\Pages\ListPosts;
use App\Filament\Support\Fields;
use App\Models\Post;
use App\Models\Term;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\ImageColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TrashedFilter;
use Filament\Tables\Table;
use Illuminate\Support\Str;

class PostResource extends Resource
{
    use UsesIdInRecordUrls;

    protected static ?string $model = Post::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedNewspaper;

    protected static string|\UnitEnum|null $navigationGroup = 'Website';

    protected static ?string $navigationLabel = 'Insights & news';

    protected static ?string $modelLabel = 'article';

    protected static ?int $navigationSort = 2;

    protected static ?string $recordTitleAttribute = 'title';

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(3)->components([
            Grid::make(1)->columnSpan(2)->schema([
                Section::make()->schema([
                    Fields::title(),
                    Fields::slug('insights'),
                    Textarea::make('excerpt')->rows(2)->maxLength(400),
                    Fields::richBody(),
                ]),
                Fields::seo(),
            ]),
            Grid::make(1)->columnSpan(1)->schema([
                Section::make('Publish')->schema([
                    Fields::status(),
                    Fields::publishedAt(),
                    Select::make('author_id')->relationship('author', 'name')->default(fn () => auth()->id())->searchable(),
                ]),
                Section::make('Organise')->schema([
                    Select::make('categories')->relationship('categories', 'name')->multiple()->preload()
                        ->createOptionForm([TextInput::make('name')->required()])
                        ->createOptionUsing(fn (array $d) => Term::create(['taxonomy' => 'category', 'name' => $d['name'], 'slug' => Str::slug($d['name'])])->id),
                    Select::make('tags')->relationship('tags', 'name')->multiple()->preload()
                        ->createOptionForm([TextInput::make('name')->required()])
                        ->createOptionUsing(fn (array $d) => Term::create(['taxonomy' => 'tag', 'name' => $d['name'], 'slug' => Str::slug($d['name'])])->id),
                ]),
                Fields::image('featured_image', 'Featured image', 'posts'),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('published_at', 'desc')
            ->modifyQueryUsing(fn ($query) => $query->with(['author', 'categories']))
            ->columns([
                ImageColumn::make('featured_image')->disk('public')->label('')->imageWidth(72)->imageHeight(44),
                TextColumn::make('title')->searchable()->weight('semibold')->wrap()->description(fn ($record) => $record->categories->pluck('name')->implode(', ')),
                TextColumn::make('author.name')->label('Author'),
                TextColumn::make('status')->badge()->color(fn ($state) => $state === 'published' ? 'success' : 'gray'),
                TextColumn::make('published_at')->date('j M Y')->sortable(),
            ])
            ->filters([SelectFilter::make('status')->options(['draft' => 'Draft', 'published' => 'Published']), TrashedFilter::make()])
            ->recordActions([
                EditAction::make(),
                Action::make('view')->icon(Heroicon::OutlinedArrowTopRightOnSquare)->color('gray')->url(fn (Post $r) => route('insights.show', $r), shouldOpenInNewTab: true),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListPosts::route('/'),
            'create' => CreatePost::route('/create'),
            'edit' => EditPost::route('/{record}/edit'),
        ];
    }

    public static function getRecordRouteKeyName(): ?string
    {
        return 'id';
    }
}
