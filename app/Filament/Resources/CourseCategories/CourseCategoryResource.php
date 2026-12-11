<?php

namespace App\Filament\Resources\CourseCategories;

use App\Filament\Resources\CourseCategories\Pages\ManageCourseCategories;
use App\Filament\Support\Fields;
use App\Models\CourseCategory;
use BackedEnum;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\ColorPicker;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\ColorColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class CourseCategoryResource extends Resource
{
    protected static ?string $model = CourseCategory::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedSquares2x2;

    protected static string|\UnitEnum|null $navigationGroup = 'Learning';

    protected static ?string $navigationLabel = 'Categories';

    protected static ?int $navigationSort = 5;

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(2)->components([
            Fields::title('name', 'Name'),
            TextInput::make('slug')->required()->rule('alpha_dash'),
            Textarea::make('description')->rows(3)->columnSpanFull(),
            ColorPicker::make('color')->label('Accent colour'),
            Fields::image('image', 'Image', 'categories'),
            TextInput::make('seo_title')->label('SEO title'),
            TextInput::make('seo_description')->label('Meta description'),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table->reorderable('sort')->defaultSort('sort')
            ->modifyQueryUsing(fn ($query) => $query->withCount('courses'))
            ->columns([
                ColorColumn::make('color')->label(''),
                TextColumn::make('name')->searchable()->weight('semibold'),
                TextColumn::make('slug')->color('gray'),
                TextColumn::make('courses_count')->label('Programmes')->alignCenter(),
            ])
            ->recordActions([EditAction::make(), DeleteAction::make()]);
    }

    public static function getPages(): array
    {
        return ['index' => ManageCourseCategories::route('/')];
    }
}
