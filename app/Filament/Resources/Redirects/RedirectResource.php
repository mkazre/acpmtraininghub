<?php

namespace App\Filament\Resources\Redirects;

use App\Filament\Resources\Redirects\Pages\ManageRedirects;
use App\Models\Redirect;
use BackedEnum;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class RedirectResource extends Resource
{
    protected static ?string $model = Redirect::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedArrowsRightLeft;

    protected static string|\UnitEnum|null $navigationGroup = 'Website';

    protected static ?int $navigationSort = 6;

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            TextInput::make('from_path')->label('Old path')->required()->prefix(url('/').'/')->placeholder('old-wordpress-page/')
                ->dehydrateStateUsing(fn ($state) => '/'.trim((string) $state, '/'))->formatStateUsing(fn ($state) => ltrim((string) $state, '/')),
            TextInput::make('to_path')->label('Redirect to')->required()->placeholder('/courses/new-slug or https://…'),
            Select::make('code')->options([301 => '301 Permanent (SEO-friendly)', 302 => '302 Temporary'])->default(301)->required(),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table->defaultSort('hits', 'desc')->columns([
            TextColumn::make('from_path')->searchable()->fontFamily('mono'),
            TextColumn::make('to_path')->searchable()->fontFamily('mono')->wrap(),
            TextColumn::make('code')->badge()->color('gray'),
            TextColumn::make('hits')->sortable(),
            TextColumn::make('last_hit_at')->since()->placeholder('Never'),
        ])->recordActions([EditAction::make(), DeleteAction::make()])->toolbarActions([DeleteBulkAction::make()]);
    }

    public static function getPages(): array
    {
        return ['index' => ManageRedirects::route('/')];
    }
}
