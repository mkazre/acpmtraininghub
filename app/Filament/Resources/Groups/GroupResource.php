<?php

namespace App\Filament\Resources\Groups;

use App\Filament\Resources\Groups\Pages\CreateGroup;
use App\Filament\Resources\Groups\Pages\EditGroup;
use App\Filament\Resources\Groups\Pages\ListGroups;
use App\Filament\Resources\Groups\RelationManagers\MembersRelationManager;
use App\Models\Group;
use BackedEnum;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class GroupResource extends Resource
{
    protected static ?string $model = Group::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedUserGroup;

    protected static string|\UnitEnum|null $navigationGroup = 'Learners';

    protected static ?string $navigationLabel = 'Groups & team seats';

    protected static ?int $navigationSort = 5;

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(2)->components([
            TextInput::make('name')->required(),
            TextInput::make('company'),
            TextInput::make('seats')->numeric()->helperText('Blank = unlimited'),
            Select::make('leaders')->relationship('leaders', 'name')->multiple()->searchable()->helperText('Group leaders see team progress on their dashboard.'),
            Select::make('courses')->relationship('courses', 'title')->multiple()->preload()->searchable()->columnSpanFull()->helperText('Members are enrolled into these programmes automatically.'),
            Textarea::make('notes')->rows(3)->columnSpanFull(),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn ($query) => $query->withCount(['members', 'courses']))
            ->columns([
                TextColumn::make('name')->searchable()->weight('semibold')->description(fn ($record) => $record->company),
                TextColumn::make('members_count')->label('Members')->formatStateUsing(fn ($state, $record) => $state.($record->seats ? ' / '.$record->seats : '')),
                TextColumn::make('courses_count')->label('Programmes'),
                TextColumn::make('leaders.name')->label('Leaders')->badge()->color('gray'),
            ])
            ->recordActions([EditAction::make()]);
    }

    public static function getRelations(): array
    {
        return [MembersRelationManager::class];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListGroups::route('/'),
            'create' => CreateGroup::route('/create'),
            'edit' => EditGroup::route('/{record}/edit'),
        ];
    }
}
