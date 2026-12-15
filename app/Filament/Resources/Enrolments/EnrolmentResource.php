<?php

namespace App\Filament\Resources\Enrolments;

use App\Filament\Resources\Enrolments\Pages\ManageEnrolments;
use App\Models\Enrolment;
use BackedEnum;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Select;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;

class EnrolmentResource extends Resource
{
    protected static ?string $model = Enrolment::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedClipboardDocumentCheck;

    protected static string|\UnitEnum|null $navigationGroup = 'Learners';

    protected static ?int $navigationSort = 2;

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(2)->components([
            Select::make('user_id')->relationship('user', 'name')->searchable()->required(),
            Select::make('course_id')->relationship('course', 'title')->searchable()->preload()->required(),
            Select::make('source')->options(['admin' => 'Admin', 'free' => 'Free', 'purchase' => 'Purchase', 'group' => 'Group', 'bundle' => 'Bundle', 'gift' => 'Gift', 'import' => 'Imported', 'access' => 'Own choice', 'company' => 'Company token'])->default('admin')->required(),
            DateTimePicker::make('enrolled_at')->default(now())->native(false),
            DateTimePicker::make('expires_at')->native(false)->helperText('Blank = lifetime'),
            DateTimePicker::make('completed_at')->native(false),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn ($query) => $query->with(['user', 'course']))
            ->defaultSort('enrolled_at', 'desc')
            ->columns([
                TextColumn::make('user.name')->label('Learner')->searchable()->description(fn ($record) => $record->user?->email),
                TextColumn::make('course.title')->label('Programme')->searchable()->wrap(),
                TextColumn::make('source')->badge()->color('gray'),
                TextColumn::make('progress_percent')->label('Progress')->suffix('%')->sortable(),
                TextColumn::make('enrolled_at')->date('j M Y')->sortable(),
                TextColumn::make('completed_at')->date('j M Y')->placeholder('—')->sortable(),
                TextColumn::make('expires_at')->date('j M Y')->placeholder('Lifetime')->toggleable(),
            ])
            ->filters([
                SelectFilter::make('course')->relationship('course', 'title')->searchable()->preload(),
                SelectFilter::make('source')->options(['admin' => 'Admin', 'free' => 'Free', 'purchase' => 'Purchase', 'group' => 'Group', 'bundle' => 'Bundle', 'gift' => 'Gift', 'import' => 'Imported', 'access' => 'Own choice', 'company' => 'Company token']),
                TernaryFilter::make('completed_at')->label('Completed')->nullable(),
            ])
            ->recordActions([EditAction::make(), DeleteAction::make()])
            ->toolbarActions([DeleteBulkAction::make()]);
    }

    public static function getPages(): array
    {
        return ['index' => ManageEnrolments::route('/')];
    }
}
