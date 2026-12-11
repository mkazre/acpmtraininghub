<?php

namespace App\Filament\Widgets;

use App\Models\Enrolment;
use Filament\Widgets\ChartWidget;
use Illuminate\Support\Facades\DB;

class RevenueByCategory extends ChartWidget
{
    protected static ?int $sort = 3;

    protected ?string $heading = 'Learners by category';

    protected ?string $description = 'Active enrolments';

    protected ?string $maxHeight = '280px';

    protected function getData(): array
    {
        $rows = Enrolment::query()
            ->join('courses', 'courses.id', '=', 'enrolments.course_id')
            ->leftJoin('course_categories', 'course_categories.id', '=', 'courses.category_id')
            ->select(DB::raw("COALESCE(course_categories.name, 'Uncategorised') as name"), DB::raw('count(*) as n'))
            ->groupBy('name')->orderByDesc('n')->limit(8)->get();

        return [
            'datasets' => [[
                'data' => $rows->pluck('n')->all(),
                'backgroundColor' => ['#012D6B', '#A29061', '#12263F', '#E2D6B4', '#4A5A6E', '#0B5CAD', '#8f7e52', '#9AA8BA'],
                'borderWidth' => 0,
            ]],
            'labels' => $rows->pluck('name')->all(),
        ];
    }

    protected function getOptions(): array
    {
        return ['plugins' => ['legend' => ['position' => 'bottom', 'labels' => ['boxWidth' => 10]]], 'cutout' => '62%', 'scales' => ['x' => ['display' => false], 'y' => ['display' => false]]];
    }

    protected function getType(): string
    {
        return 'doughnut';
    }
}
