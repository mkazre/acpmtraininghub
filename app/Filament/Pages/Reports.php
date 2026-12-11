<?php

namespace App\Filament\Pages;

use App\Models\Course;
use App\Models\CpdEntry;
use App\Models\Enrolment;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\QuizAttempt;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Livewire\Attributes\Url;

/** LearnDash ProPanel-style reporting with CSV exports. */
class Reports extends Page
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedPresentationChartLine;

    protected static string|\UnitEnum|null $navigationGroup = 'Insights';

    protected static ?int $navigationSort = 1;

    protected string $view = 'filament.reports';

    #[Url]
    public string $from = '';

    #[Url]
    public string $to = '';

    #[Url]
    public string $course = '';

    public function mount(): void
    {
        $this->from = $this->from ?: now()->subDays(89)->toDateString();
        $this->to = $this->to ?: now()->toDateString();
    }

    protected function range(): array
    {
        return [Carbon::parse($this->from)->startOfDay(), Carbon::parse($this->to)->endOfDay()];
    }

    public function preset(int $days): void
    {
        $this->from = now()->subDays($days - 1)->toDateString();
        $this->to = now()->toDateString();
    }

    protected function getViewData(): array
    {
        [$a, $b] = $this->range();
        $courseScope = fn ($q) => $this->course ? $q->where('course_id', $this->course) : $q;

        $enrolments = $courseScope(Enrolment::whereBetween('enrolled_at', [$a, $b]))->count();
        $completions = $courseScope(Enrolment::whereBetween('completed_at', [$a, $b]))->count();
        $revenue = (int) Order::where('status', 'paid')->whereBetween('paid_at', [$a, $b])
            ->when($this->course, fn ($query) => $query->whereHas('items.product', fn ($p) => $p->where('course_id', $this->course)))->sum('total_cents');
        $orders = Order::where('status', 'paid')->whereBetween('paid_at', [$a, $b])->count();
        $cpd = (float) $courseScope(CpdEntry::whereBetween('awarded_at', [$a, $b]))->sum('credits');
        $attempts = QuizAttempt::whereBetween('submitted_at', [$a, $b])->when($this->course, fn ($query) => $query->whereHas('quiz', fn ($z) => $z->where('course_id', $this->course)));
        $avgScore = (clone $attempts)->avg('percent');
        $passRate = (clone $attempts)->count() ? round((clone $attempts)->where('passed', true)->count() / (clone $attempts)->count() * 100) : null;

        $perCourse = Course::query()
            ->when($this->course, fn ($query) => $query->whereKey($this->course))
            ->withCount([
                'enrolments as enrolled' => fn ($query) => $query->whereBetween('enrolled_at', [$a, $b]),
                'enrolments as completed' => fn ($query) => $query->whereBetween('completed_at', [$a, $b]),
                'enrolments as total_learners',
            ])
            ->withAvg('enrolments as avg_progress', 'progress_percent')
            ->orderByDesc('enrolled')->limit(25)->get();

        $quizzes = QuizAttempt::query()->whereBetween('submitted_at', [$a, $b])
            ->join('quizzes', 'quizzes.id', '=', 'quiz_attempts.quiz_id')
            ->when($this->course, fn ($query) => $query->where('quizzes.course_id', $this->course))
            ->select('quizzes.title', DB::raw('count(*) as attempts'), DB::raw('avg(percent) as avg_score'), DB::raw('sum(case when passed = 1 then 1 else 0 end) as passes'))
            ->groupBy('quizzes.id', 'quizzes.title')->orderByDesc('attempts')->limit(10)->get();

        return compact('enrolments', 'completions', 'revenue', 'orders', 'cpd', 'avgScore', 'passRate', 'perCourse', 'quizzes') + [
            'courses' => Course::orderBy('title')->pluck('title', 'id'),
        ];
    }

    protected function getHeaderActions(): array
    {
        return [
            ActionGroup::make([
                $this->export('enrolments', 'Enrolments & progress'),
                $this->export('completions', 'Completions'),
                $this->export('quizzes', 'Quiz attempts & scores'),
                $this->export('cpd', 'CPD ledger'),
                $this->export('revenue', 'Sales & VAT'),
            ])->label('Export CSV')->icon(Heroicon::OutlinedArrowDownTray)->button()->color('primary'),
        ];
    }

    protected function export(string $type, string $label): Action
    {
        return Action::make('export_'.$type)->label($label)->action(function () use ($type) {
            [$a, $b] = $this->range();
            [$head, $rows] = match ($type) {
                'enrolments' => [['Learner', 'Email', 'Company', 'Programme', 'Source', 'Enrolled', 'Progress %', 'Completed', 'Expires'],
                    Enrolment::with(['user', 'course'])->whereBetween('enrolled_at', [$a, $b])->when($this->course, fn ($query) => $query->where('course_id', $this->course))->cursor()
                        ->map(fn ($e) => [$e->user?->name, $e->user?->email, $e->user?->company, $e->course?->title, $e->source, $e->enrolled_at?->toDateString(), $e->progress_percent, $e->completed_at?->toDateString(), $e->expires_at?->toDateString()])],
                'completions' => [['Learner', 'Email', 'Member no', 'Programme', 'CPD credits', 'Completed', 'Certificate'],
                    Enrolment::with(['user.certificates', 'course'])->whereBetween('completed_at', [$a, $b])->when($this->course, fn ($query) => $query->where('course_id', $this->course))->cursor()
                        ->map(fn ($e) => [$e->user?->name, $e->user?->email, $e->user?->member_no, $e->course?->title, $e->course?->cpd_credits, $e->completed_at?->toDateString(), $e->user?->certificates->firstWhere('course_id', $e->course_id)?->number])],
                'quizzes' => [['Learner', 'Email', 'Quiz', 'Programme', 'Score %', 'Passed', 'Submitted'],
                    QuizAttempt::with(['user', 'quiz.course'])->whereBetween('submitted_at', [$a, $b])->when($this->course, fn ($query) => $query->whereHas('quiz', fn ($z) => $z->where('course_id', $this->course)))->cursor()
                        ->map(fn ($t) => [$t->user?->name, $t->user?->email, $t->quiz?->title, $t->quiz?->course?->title, $t->percent, $t->passed ? 'Yes' : ($t->passed === null ? 'Pending' : 'No'), $t->submitted_at?->toDateTimeString()])],
                'cpd' => [['Learner', 'Email', 'Council reg no', 'Description', 'Source', 'Credits', 'Cycle', 'Awarded'],
                    CpdEntry::with('user')->whereBetween('awarded_at', [$a, $b])->when($this->course, fn ($query) => $query->where('course_id', $this->course))->cursor()
                        ->map(fn ($c) => [$c->user?->name, $c->user?->email, $c->user?->council_reg_no, $c->description, $c->source, $c->credits, $c->cycle_year, $c->awarded_at?->toDateString()])],
                'revenue' => [['Order', 'Invoice', 'Date', 'Customer', 'Email', 'Company', 'Items', 'Subtotal', 'Discount', 'VAT', 'Total', 'Gateway', 'Status'],
                    Order::with(['user', 'items'])->whereIn('status', ['paid', 'refunded', 'partially_refunded'])->whereBetween('paid_at', [$a, $b])->cursor()
                        ->map(fn ($o) => [$o->number, $o->invoice_number, $o->paid_at?->toDateString(), $o->user?->name, $o->user?->email, $o->billing['company'] ?? '', $o->items->pluck('name')->implode('; '),
                            $o->subtotal_cents / 100, $o->discount_cents / 100, $o->vat_cents / 100, $o->total_cents / 100, $o->gateway, $o->status])],
            };

            return response()->streamDownload(function () use ($head, $rows) {
                $out = fopen('php://output', 'w');
                fwrite($out, "\xEF\xBB\xBF");
                fputcsv($out, $head);
                foreach ($rows as $r) {
                    fputcsv($out, $r);
                }
                fclose($out);
            }, "acpm-{$type}-{$this->from}-to-{$this->to}.csv", ['Content-Type' => 'text/csv']);
        });
    }
}
