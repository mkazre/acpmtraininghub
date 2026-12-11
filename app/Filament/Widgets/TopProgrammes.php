<?php

namespace App\Filament\Widgets;

use App\Filament\Resources\Courses\CourseResource;
use App\Models\Course;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Filament\Widgets\TableWidget;

class TopProgrammes extends TableWidget
{
    protected static ?int $sort = 4;

    protected int|string|array $columnSpan = ['md' => 2, 'xl' => 2];

    protected static ?string $heading = 'Top programmes';

    public function table(Table $table): Table
    {
        return $table
            ->query(Course::query()->withCount(['enrolments', 'enrolments as completions_count' => fn ($query) => $query->whereNotNull('completed_at')])->withAvg(['reviews' => fn ($query) => $query->where('is_approved', true)], 'rating')->orderByDesc('enrolments_count'))
            ->paginated([5])
            ->columns([
                TextColumn::make('title')->weight('semibold')->wrap()->url(fn (Course $r) => CourseResource::getUrl('edit', ['record' => $r])),
                TextColumn::make('enrolments_count')->label('Learners')->alignCenter(),
                TextColumn::make('completions_count')->label('Completion rate')->alignCenter()
                    ->formatStateUsing(fn ($state, Course $r) => $r->enrolments_count ? round($state / $r->enrolments_count * 100).'%' : '—'),
                TextColumn::make('reviews_avg_rating')->label('Rating')->alignCenter()->formatStateUsing(fn ($state) => $state ? number_format($state, 1).' ★' : '—'),
            ]);
    }
}
