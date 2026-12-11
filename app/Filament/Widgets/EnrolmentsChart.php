<?php

namespace App\Filament\Widgets;

use App\Models\Enrolment;
use Filament\Widgets\ChartWidget;

class EnrolmentsChart extends ChartWidget
{
    protected static ?int $sort = 2;

    protected ?string $heading = 'Enrolments & completions';

    protected ?string $description = 'Last 12 weeks';

    protected int|string|array $columnSpan = ['md' => 2, 'xl' => 2];

    protected ?string $maxHeight = '280px';

    protected function getData(): array
    {
        $weeks = collect(range(11, 0))->map(fn ($w) => now()->startOfWeek()->subWeeks($w));
        $count = fn (string $col) => $weeks->map(fn ($start) => Enrolment::whereBetween($col, [$start, $start->copy()->endOfWeek()])->count())->all();

        return [
            'datasets' => [
                ['label' => 'Enrolments', 'data' => $count('enrolled_at'), 'borderColor' => '#012D6B', 'backgroundColor' => 'rgba(1,45,107,.08)', 'fill' => true, 'tension' => .35, 'pointRadius' => 3],
                ['label' => 'Completions', 'data' => $count('completed_at'), 'borderColor' => '#A29061', 'backgroundColor' => 'rgba(162,144,97,.10)', 'fill' => true, 'tension' => .35, 'pointRadius' => 3],
            ],
            'labels' => $weeks->map(fn ($d) => $d->format('j M'))->all(),
        ];
    }

    protected function getType(): string
    {
        return 'line';
    }
}
