<?php

namespace App\Filament\Resources\ReusableBlocks;

use App\Support\VisualBuilder;
use App\Filament\Resources\ReusableBlocks\Pages\CreateReusableBlock;
use App\Filament\Resources\ReusableBlocks\Pages\EditReusableBlock;
use App\Filament\Resources\ReusableBlocks\Pages\ListReusableBlocks;
use App\Filament\Support\RevisionsRelationManager;
use App\Models\ReusableBlock;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class ReusableBlockResource extends Resource
{
    protected static ?string $model = ReusableBlock::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedPuzzlePiece;

    protected static string|\UnitEnum|null $navigationGroup = 'Design';

    protected static ?string $navigationLabel = 'Reusable blocks';

    protected static ?int $navigationSort = 4;

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            TextInput::make('name')->required(),
            TextInput::make('category')->placeholder('e.g. Call to action')->datalist(fn () => ReusableBlock::distinct()->pluck('category')->filter()->all()),
            Toggle::make('is_global')->label('Global block')->helperText('Global blocks stay in sync everywhere they are used. Non-global blocks are copied into the page.'),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table->columns([
            TextColumn::make('name')->weight('semibold')->searchable(),
            TextColumn::make('category')->badge()->color('gray'),
            IconColumn::make('is_global')->label('Global')->boolean(),
            TextColumn::make('updated_at')->since(),
        ])->recordActions([
            Action::make('design')->icon(Heroicon::OutlinedPaintBrush)->color('warning')->url(fn (ReusableBlock $r) => VisualBuilder::urlFor('block', $r->id)),
            EditAction::make(), DeleteAction::make(),
        ]);
    }

    public static function getRelations(): array
    {
        return [RevisionsRelationManager::class];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListReusableBlocks::route('/'),
            'create' => CreateReusableBlock::route('/create'),
            'edit' => EditReusableBlock::route('/{record}/edit'),
        ];
    }
}
