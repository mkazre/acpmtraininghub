<?php

namespace App\Filament\Resources\Comments;

use App\Filament\Resources\Comments\Pages\ManageComments;
use App\Models\Comment;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\BulkAction;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Forms\Components\Textarea;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\ToggleColumn;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Collection;

class CommentResource extends Resource
{
    protected static ?string $model = Comment::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedChatBubbleLeftRight;

    protected static string|\UnitEnum|null $navigationGroup = 'Learners';

    protected static ?string $navigationLabel = 'Discussions';

    protected static ?int $navigationSort = 9;

    public static function canCreate(): bool
    {
        return false;
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('created_at', 'desc')
            ->modifyQueryUsing(fn ($query) => $query->with(['user', 'commentable']))
            ->columns([
                TextColumn::make('body')->wrap()->limit(160)->description(fn (Comment $r) => 'on '.($r->commentable?->title ?? 'deleted item').($r->parent_id ? ' · reply' : '')),
                TextColumn::make('user.name')->label('By'),
                IconColumn::make('is_answer')->label('Answer')->boolean(),
                ToggleColumn::make('is_approved')->label('Visible'),
                TextColumn::make('created_at')->since()->sortable(),
            ])
            ->filters([TernaryFilter::make('is_approved')->label('Visible')])
            ->recordActions([
                Action::make('reply')->icon(Heroicon::OutlinedArrowUturnLeft)->schema([Textarea::make('body')->required()->rows(4)])
                    ->action(fn (Comment $r, array $data) => Comment::create([
                        'user_id' => auth()->id(), 'commentable_type' => $r->commentable_type, 'commentable_id' => $r->commentable_id,
                        'parent_id' => $r->parent_id ?? $r->id, 'body' => $data['body'], 'is_approved' => true, 'is_answer' => true,
                    ])),
                DeleteAction::make(),
            ])
            ->toolbarActions([
                BulkAction::make('hide')->icon(Heroicon::OutlinedEyeSlash)->action(fn (Collection $r) => $r->each->update(['is_approved' => false])),
                DeleteBulkAction::make(),
            ]);
    }

    public static function getPages(): array
    {
        return ['index' => ManageComments::route('/')];
    }
}
