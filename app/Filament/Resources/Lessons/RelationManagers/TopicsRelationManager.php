<?php

namespace App\Filament\Resources\Lessons\RelationManagers;

use App\Filament\Resources\Lessons\LessonResource;
use App\Filament\Support\Fields;
use Filament\Actions\CreateAction;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\TextInput;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class TopicsRelationManager extends RelationManager
{
    protected static string $relationship = 'topics';

    public function form(Schema $schema): Schema
    {
        return $schema->columns(2)->components([
            Fields::title(),
            TextInput::make('slug')->required()->rule('alpha_dash'),
            TextInput::make('duration_label')->placeholder('e.g. 5 min'),
            TextInput::make('timer_seconds')->label('Minimum time (seconds)')->numeric(),
            Fields::richBody('body', 'Topic content'),
            Section::make('Video')->columns(2)->columnSpanFull()->schema(array_values(array_filter(LessonResource::videoFields(), fn ($f) => $f->getName() !== 'video_duration_seconds'))),
            Section::make('Materials')->columnSpanFull()->schema([LessonResource::materials()]),
        ]);
    }

    public function table(Table $table): Table
    {
        return $table
            ->reorderable('sort')
            ->defaultSort('sort')
            ->columns([
                TextColumn::make('title')->weight('semibold'),
                IconColumn::make('video_url')->label('Video')->icon(fn ($state) => $state ? 'heroicon-o-play-circle' : null),
                TextColumn::make('duration_label')->label('Duration')->placeholder('—'),
            ])
            ->headerActions([CreateAction::make()->slideOver()])
            ->recordActions([EditAction::make()->slideOver(), DeleteAction::make()]);
    }
}
