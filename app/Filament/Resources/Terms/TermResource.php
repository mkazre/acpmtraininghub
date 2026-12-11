<?php

namespace App\Filament\Resources\Terms;

use App\Filament\Resources\Terms\Pages\ManageTerms;
use App\Filament\Support\Fields;
use App\Models\Term;
use BackedEnum;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;

class TermResource extends Resource
{
    protected static ?string $model = Term::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedTag;

    protected static string|\UnitEnum|null $navigationGroup = 'Website';

    protected static ?string $navigationLabel = 'Categories & tags';

    protected static ?int $navigationSort = 3;

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Select::make('taxonomy')->options(['category' => 'Category', 'tag' => 'Tag'])->default('category')->required(),
            Fields::title('name', 'Name'),
            TextInput::make('slug')->required()->rule('alpha_dash'),
            Textarea::make('description')->rows(2),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table->columns([
            TextColumn::make('name')->searchable()->weight('semibold'),
            TextColumn::make('taxonomy')->badge()->color('gray'),
            TextColumn::make('slug')->color('gray'),
            TextColumn::make('posts_count')->counts('posts')->label('Articles'),
        ])->filters([SelectFilter::make('taxonomy')->options(['category' => 'Category', 'tag' => 'Tag'])])
            ->recordActions([EditAction::make(), DeleteAction::make()]);
    }

    public static function getPages(): array
    {
        return ['index' => ManageTerms::route('/')];
    }
}
