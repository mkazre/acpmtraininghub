<?php

namespace App\Filament\Resources\CpdEntries;

use App\Filament\Resources\CpdEntries\Pages\ManageCpdEntries;
use App\Models\CpdEntry;
use BackedEnum;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;

class CpdEntryResource extends Resource
{
    protected static ?string $model = CpdEntry::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedChartBar;

    protected static string|\UnitEnum|null $navigationGroup = 'Learners';

    protected static ?string $navigationLabel = 'CPD ledger';

    protected static ?int $navigationSort = 5;

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(2)->components([
            Select::make('user_id')->relationship('user', 'name')->searchable()->required()->hiddenOn(RelationManager::class),
            Select::make('course_id')->relationship('course', 'title')->searchable()->preload(),
            TextInput::make('credits')->numeric()->step('0.25')->required(),
            TextInput::make('cycle_year')->numeric()->default(now()->year)->required(),
            Select::make('source')->options(['course' => 'Programme completion', 'session' => 'Live session', 'external' => 'External activity', 'manual' => 'Manual adjustment'])->default('manual')->required(),
            DateTimePicker::make('awarded_at')->default(now())->native(false),
            TextInput::make('description')->required()->columnSpanFull(),
            Textarea::make('notes')->rows(2)->columnSpanFull(),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('awarded_at', 'desc')
            ->modifyQueryUsing(fn ($query) => $query->with('user'))
            ->columns([
                TextColumn::make('user.name')->label('Learner')->searchable(),
                TextColumn::make('description')->wrap()->searchable(),
                TextColumn::make('source')->badge()->color('gray'),
                TextColumn::make('credits')->numeric(2)->summarize(\Filament\Tables\Columns\Summarizers\Sum::make()->label('Total')),
                TextColumn::make('cycle_year')->label('Cycle'),
                TextColumn::make('awarded_at')->date('j M Y')->sortable(),
            ])
            ->filters([
                SelectFilter::make('cycle_year')->options(fn () => CpdEntry::distinct()->orderByDesc('cycle_year')->pluck('cycle_year', 'cycle_year')),
                SelectFilter::make('source')->options(['course' => 'Programme', 'session' => 'Live session', 'external' => 'External', 'manual' => 'Manual']),
            ])
            ->recordActions([EditAction::make(), DeleteAction::make()]);
    }

    public static function getPages(): array
    {
        return ['index' => ManageCpdEntries::route('/')];
    }
}
