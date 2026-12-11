<?php

namespace App\Filament\Widgets;

use App\Models\Assignment;
use App\Models\CpdEntry;
use App\Models\Enrolment;
use App\Models\Order;
use App\Models\QuizAttempt;
use App\Models\User;
use App\Support\Money;
use Filament\Support\Icons\Heroicon;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;

class KpiOverview extends StatsOverviewWidget
{
    protected static ?int $sort = 1;

    protected function spark(string $model, string $col = 'created_at', ?callable $scope = null, string $sum = null): array
    {
        return collect(range(13, 0))->map(function ($d) use ($model, $col, $scope, $sum) {
            $q = $model::query()->whereDate($col, now()->subDays($d)->toDateString());
            if ($scope) {
                $scope($q);
            }

            return $sum ? (int) $q->sum($sum) : $q->count();
        })->all();
    }

    protected function trend(int $now, int $before): array
    {
        if ($before === 0) {
            return [$now > 0 ? 'New this month' : 'No change', 'success', Heroicon::OutlinedArrowTrendingUp];
        }
        $pct = round(($now - $before) / $before * 100);

        return [($pct >= 0 ? '+' : '').$pct.'% vs previous 30 days', $pct >= 0 ? 'success' : 'danger', $pct >= 0 ? Heroicon::OutlinedArrowTrendingUp : Heroicon::OutlinedArrowTrendingDown];
    }

    protected function getStats(): array
    {
        $d30 = now()->subDays(30);
        $d60 = now()->subDays(60);
        $paid = fn ($query) => $query->where('status', 'paid');

        $rev = (int) Order::where('status', 'paid')->where('paid_at', '>=', $d30)->sum('total_cents');
        $revPrev = (int) Order::where('status', 'paid')->whereBetween('paid_at', [$d60, $d30])->sum('total_cents');
        $enr = Enrolment::where('enrolled_at', '>=', $d30)->count();
        $enrPrev = Enrolment::whereBetween('enrolled_at', [$d60, $d30])->count();
        $comp = Enrolment::where('completed_at', '>=', $d30)->count();
        $compPrev = Enrolment::whereBetween('completed_at', [$d60, $d30])->count();
        $learners = User::count();
        $newLearners = User::where('created_at', '>=', $d30)->count();
        $pending = Assignment::where('status', 'pending')->count() + QuizAttempt::where('status', 'pending_review')->count();

        [$rt, $rc, $ri] = $this->trend($rev, $revPrev);
        [$et, $ec, $ei] = $this->trend($enr, $enrPrev);
        [$ct, $cc, $ci] = $this->trend($comp, $compPrev);

        return [
            Stat::make('Revenue · 30 days', Money::format($rev))->description($rt)->descriptionIcon($ri)->color($rc)
                ->chart($this->spark(Order::class, 'paid_at', $paid, 'total_cents')),
            Stat::make('New enrolments · 30 days', number_format($enr))->description($et)->descriptionIcon($ei)->color($ec)
                ->chart($this->spark(Enrolment::class, 'enrolled_at')),
            Stat::make('Completions · 30 days', number_format($comp))->description($ct)->descriptionIcon($ci)->color($cc)
                ->chart($this->spark(Enrolment::class, 'completed_at')),
            Stat::make('People', number_format($learners))->description('+'.$newLearners.' joined in 30 days')->descriptionIcon(Heroicon::OutlinedUserPlus)->color('primary')
                ->chart($this->spark(User::class)),
            Stat::make('CPD credits awarded · '.now()->year, rtrim(rtrim(number_format((float) CpdEntry::where('cycle_year', now()->year)->sum('credits'), 1), '0'), '.'))
                ->description('Across '.CpdEntry::where('cycle_year', now()->year)->distinct('user_id')->count('user_id').' professionals')->descriptionIcon(Heroicon::OutlinedTrophy)->color('warning'),
            Stat::make('Awaiting grading', $pending)->description($pending ? 'Assignments & essays to review' : 'All caught up')
                ->descriptionIcon($pending ? Heroicon::OutlinedClock : Heroicon::OutlinedCheckCircle)->color($pending ? 'warning' : 'success')
                ->url($pending ? \App\Filament\Resources\Assignments\AssignmentResource::getUrl() : null),
        ];
    }
}
