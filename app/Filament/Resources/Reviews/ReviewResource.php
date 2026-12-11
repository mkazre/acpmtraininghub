<?php

namespace App\Filament\Resources\Reviews;

use App\Filament\Resources\Reviews\Pages\ManageReviews;
use App\Models\Review;
use BackedEnum;
use Filament\Actions\BulkAction;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\ToggleColumn;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Collection;

class ReviewResource extends Resource
{
    protected static ?string $model = Review::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedStar;

    protected static string|\UnitEnum|null $navigationGroup = 'Learners';

    protected static ?int $navigationSort = 8;

    public static function getNavigationBadge(): ?string
    {
        return Review::where('is_approved', false)->count() ?: null;
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Select::make('rating')->options([5 => '★★★★★', 4 => '★★★★', 3 => '★★★', 2 => '★★', 1 => '★'])->required(),
            TextInput::make('title'),
            Textarea::make('body')->rows(4),
            Toggle::make('is_approved')->label('Approved (visible on programme page)'),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('created_at', 'desc')
            ->modifyQueryUsing(fn ($query) => $query->with(['user', 'course']))
            ->columns([
                TextColumn::make('rating')->formatStateUsing(fn ($state) => str_repeat('★', (int) $state).str_repeat('☆', 5 - (int) $state))->color('warning'),
                TextColumn::make('title')->weight('semibold')->description(fn ($record) => \Illuminate\Support\Str::limit($record->body, 90))->wrap(),
                TextColumn::make('course.title')->label('Programme')->wrap(),
                TextColumn::make('user.name')->label('By'),
                ToggleColumn::make('is_approved')->label('Approved'),
                TextColumn::make('created_at')->since(),
            ])
            ->filters([TernaryFilter::make('is_approved')->label('Approved')])
            ->recordActions([EditAction::make(), DeleteAction::make()])
            ->toolbarActions([BulkAction::make('approve')->icon(Heroicon::OutlinedCheck)->action(fn (Collection $r) => $r->each->update(['is_approved' => true]))->deselectRecordsAfterCompletion()]);
    }

    public static function getPages(): array
    {
        return ['index' => ManageReviews::route('/')];
    }
}
