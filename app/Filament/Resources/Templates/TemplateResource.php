<?php

namespace App\Filament\Resources\Templates;

use App\Support\VisualBuilder;
use App\Filament\Resources\Templates\Pages\CreateTemplate;
use App\Filament\Resources\Templates\Pages\EditTemplate;
use App\Filament\Resources\Templates\Pages\ListTemplates;
use App\Filament\Support\RevisionsRelationManager;
use App\Models\Course;
use App\Models\CourseCategory;
use App\Models\Template;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

/** Oxygen-style templates: header, footer, archive and single layouts with conditions. */
class TemplateResource extends Resource
{
    protected static ?string $model = Template::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedSquare3Stack3d;

    protected static string|\UnitEnum|null $navigationGroup = 'Design';

    protected static ?int $navigationSort = 3;

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(2)->components([
            TextInput::make('name')->required(),
            Select::make('type')->options(Template::TYPES)->required()->live(),
            Toggle::make('is_default')->label('Default for this type')->helperText('Used when no conditional template matches.'),
            Section::make('Conditions')->description('Apply this template only to specific programmes or categories.')->columnSpanFull()->columns(2)
                ->visible(fn (Get $get) => in_array($get('type'), ['course_single', 'lesson']))
                ->schema([
                    Select::make('conditions.category_ids')->label('Categories')->multiple()->options(fn () => CourseCategory::pluck('name', 'id')),
                    Select::make('conditions.course_ids')->label('Programmes')->multiple()->searchable()->options(fn () => Course::pluck('title', 'id')),
                ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table->columns([
            TextColumn::make('name')->weight('semibold'),
            TextColumn::make('type')->badge()->formatStateUsing(fn ($state) => Template::TYPES[$state] ?? $state)->color('gray'),
            IconColumn::make('is_default')->label('Default')->boolean(),
            TextColumn::make('updated_at')->since(),
        ])->recordActions([
            Action::make('design')->icon(Heroicon::OutlinedPaintBrush)->color('warning')->url(fn (Template $r) => VisualBuilder::urlFor('template', $r->id)),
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
            'index' => ListTemplates::route('/'),
            'create' => CreateTemplate::route('/create'),
            'edit' => EditTemplate::route('/{record}/edit'),
        ];
    }
}
