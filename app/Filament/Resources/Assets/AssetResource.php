<?php

namespace App\Filament\Resources\Assets;

use App\Filament\Resources\Assets\Pages\EditAsset;
use App\Filament\Resources\Assets\Pages\ListAssets;
use App\Models\Asset;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\BulkAction;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Text;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\ImageColumn;
use Filament\Tables\Columns\Layout\Stack;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\HtmlString;

class AssetResource extends Resource
{
    protected static ?string $model = Asset::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedPhoto;

    protected static string|\UnitEnum|null $navigationGroup = 'Website';

    protected static ?string $navigationLabel = 'Media library';

    protected static ?string $modelLabel = 'file';

    protected static ?int $navigationSort = 4;

    public static function folderSelect(): Select
    {
        return Select::make('media_folder_id')->label('Folder')->relationship('folder', 'name')
            ->createOptionForm([TextInput::make('name')->required()]);
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(3)->components([
            Section::make()->columnSpan(1)->schema([
                Text::make(fn (?Asset $record) => new HtmlString($record?->url
                    ? (str_starts_with((string) $record->getFirstMedia('file')?->mime_type, 'image/')
                        ? '<img src="'.e($record->url).'" style="max-width:100%;border:1px solid #E3E7ED">'
                        : '<a href="'.e($record->url).'" target="_blank">Open file</a>')
                    : '')),
                Text::make(fn (?Asset $record) => $record?->getFirstMedia('file') ? $record->getFirstMedia('file')->file_name.' · '.$record->getFirstMedia('file')->human_readable_size : ''),
                TextInput::make('public_url')->label('URL')->readOnly()->dehydrated(false)
                    ->formatStateUsing(fn (?Asset $record) => $record?->url)->copyable(),
            ]),
            Section::make('Details')->columnSpan(2)->schema([
                TextInput::make('title')->required(),
                TextInput::make('alt')->label('Alt text')->helperText('Describe the image for screen readers and SEO.'),
                Textarea::make('caption')->rows(2),
                static::folderSelect(),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('created_at', 'desc')
            ->modifyQueryUsing(fn ($query) => $query->with('media'))
            ->contentGrid(['sm' => 2, 'md' => 4, 'xl' => 6])
            ->paginationPageOptions([24, 48, 96])
            ->columns([
                Stack::make([
                    ImageColumn::make('thumb')->state(fn (Asset $r) => $r->thumb_url)->imageHeight(130)->extraImgAttributes(['style' => 'width:100%;object-fit:cover'])
                        ->defaultImageUrl(fn () => 'data:image/svg+xml;utf8,'.rawurlencode('<svg xmlns="http://www.w3.org/2000/svg" width="400" height="300"><rect width="100%" height="100%" fill="#E8EEF7"/><text x="50%" y="54%" font-family="sans-serif" font-size="40" fill="#012D6B" text-anchor="middle">FILE</text></svg>')),
                    TextColumn::make('title')->searchable()->weight('semibold')->limit(28),
                    TextColumn::make('folder.name')->color('gray')->size('xs'),
                ])->space(2),
            ])
            ->filters([SelectFilter::make('folder')->relationship('folder', 'name')])
            ->recordActions([
                Action::make('copy')->label('URL')->icon(Heroicon::OutlinedLink)->color('gray')
                    ->action(fn () => null)
                    ->extraAttributes(fn (Asset $r) => ['x-on:click.prevent' => 'navigator.clipboard.writeText('.\Illuminate\Support\Js::from($r->url).'); $tooltip(\'Copied\', { timeout: 1500 })']),
                EditAction::make(),
                DeleteAction::make(),
            ])
            ->toolbarActions([
                BulkAction::make('move')->label('Move to folder')->icon(Heroicon::OutlinedFolder)->schema([static::folderSelect()])
                    ->action(fn (Collection $r, array $data) => $r->each->update(['media_folder_id' => $data['media_folder_id']])),
                DeleteBulkAction::make(),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListAssets::route('/'),
            'edit' => EditAsset::route('/{record}/edit'),
        ];
    }
}
