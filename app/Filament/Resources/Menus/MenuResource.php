<?php

namespace App\Filament\Resources\Menus;

use App\Filament\Resources\Menus\Pages\CreateMenu;
use App\Filament\Resources\Menus\Pages\EditMenu;
use App\Filament\Resources\Menus\Pages\ListMenus;
use App\Models\Course;
use App\Models\CourseCategory;
use App\Models\Menu;
use App\Models\MenuItem;
use App\Models\Page;
use BackedEnum;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

/** WordPress-style menu builder: drag to reorder, nest one level for dropdowns. */
class MenuResource extends Resource
{
    protected static ?string $model = Menu::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedBars3;

    protected static string|\UnitEnum|null $navigationGroup = 'Design';

    protected static ?int $navigationSort = 2;

    public static function itemSchema(bool $withChildren): array
    {
        $fields = [
            TextInput::make('label')->required()->columnSpan(2),
            Select::make('type')->options(MenuItem::TYPES)->default('url')->required()->live(),
            Select::make('target_id')->label('Link to')->searchable()->required()
                ->options(fn (Get $get) => match ($get('type')) {
                    'page' => Page::orderBy('title')->pluck('title', 'id'),
                    'course' => Course::orderBy('title')->pluck('title', 'id'),
                    'category' => CourseCategory::orderBy('sort')->pluck('name', 'id'),
                    default => [],
                })
                ->visible(fn (Get $get) => in_array($get('type'), ['page', 'course', 'category'])),
            TextInput::make('url')->label('URL')->required()->visible(fn (Get $get) => $get('type') === 'url'),
            Select::make('url')->label('Page')->options(MenuItem::ROUTES)->required()->visible(fn (Get $get) => $get('type') === 'route'),
            Select::make('visibility')->options(['all' => 'Everyone', 'guests' => 'Logged-out only', 'auth' => 'Logged-in only'])->default('all'),
            Toggle::make('new_tab')->label('New tab')->inline(false),
        ];
        if ($withChildren) {
            $fields[] = Repeater::make('children')->label('Dropdown items')->schema(static::itemSchema(false))->columns(4)
                ->columnSpanFull()->defaultItems(0)->reorderable()->collapsible()->collapsed()
                ->itemLabel(fn (array $state) => $state['label'] ?? null)->addActionLabel('Add dropdown item');
        }

        return $fields;
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make()->columns(2)->columnSpanFull()->schema([
                TextInput::make('name')->required(),
                Select::make('location')->options(Menu::LOCATIONS)->unique(ignoreRecord: true)->helperText('Where the menu appears on the site.'),
            ]),
            Section::make('Menu structure')->description('Drag to reorder. Add dropdown items inside any top-level item.')->columnSpanFull()->schema([
                Repeater::make('tree')->hiddenLabel()->schema(static::itemSchema(true))->columns(4)
                    ->reorderable()->collapsible()->cloneable()->defaultItems(0)
                    ->itemLabel(fn (array $state) => ($state['label'] ?? 'Item').(! empty($state['children']) ? '  ▾ '.count($state['children']) : ''))
                    ->addActionLabel('Add menu item'),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table->columns([
            TextColumn::make('name')->weight('semibold'),
            TextColumn::make('location')->formatStateUsing(fn ($state) => Menu::LOCATIONS[$state] ?? $state)->badge()->color('gray'),
            TextColumn::make('items_count')->counts('items')->label('Items'),
        ])->recordActions([EditAction::make()]);
    }

    /** DB → nested repeater state. */
    public static function toTree(Menu $menu): array
    {
        $map = fn (MenuItem $i) => $i->only('label', 'type', 'target_id', 'url', 'visibility', 'new_tab');

        return $menu->items()->whereNull('parent_id')->orderBy('sort')->with('children')->get()
            ->map(fn ($i) => $map($i) + ['children' => $i->children->map($map)->values()->all()])->values()->all();
    }

    /** Nested repeater state → DB (rebuilds items). */
    public static function saveTree(Menu $menu, array $tree): void
    {
        $menu->items()->delete();
        $clean = fn (array $d) => array_intersect_key($d, array_flip(['label', 'type', 'target_id', 'url', 'visibility', 'new_tab']));
        foreach (array_values($tree) as $i => $node) {
            $parent = $menu->items()->create($clean($node) + ['sort' => $i]);
            foreach (array_values($node['children'] ?? []) as $j => $child) {
                $menu->items()->create($clean($child) + ['parent_id' => $parent->id, 'sort' => $j]);
            }
        }
        \Illuminate\Support\Facades\Cache::forget('menus');
    }

    public static function getPages(): array
    {
        return [
            'index' => ListMenus::route('/'),
            'create' => CreateMenu::route('/create'),
            'edit' => EditMenu::route('/{record}/edit'),
        ];
    }
}
