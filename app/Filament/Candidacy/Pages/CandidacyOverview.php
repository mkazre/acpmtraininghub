<?php

namespace App\Filament\Candidacy\Pages;

use App\Filament\Candidacy\Resources\Candidates\CandidateResource;
use App\Models\Candidacy\Cohort;
use App\Models\Candidacy\Stage;
use App\Models\Candidate;
use App\Models\CandidateAction;
use App\Models\CandidateEvidence;
use App\Models\CandidateIdp;
use App\Services\Candidacy\Access;
use BackedEnum;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Livewire\Attributes\Url;

/** Cohort overview and operational queues. Every count opens the records behind it. */
class CandidacyOverview extends Page
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedPresentationChartLine;

    protected static string|\UnitEnum|null $navigationGroup = 'Structured Candidacy';

    protected static ?string $navigationLabel = 'Overview';

    protected static ?string $title = 'Structured Candidacy overview';

    protected static ?int $navigationSort = 1;

    protected string $view = 'filament.candidacy.overview';

    #[Url]
    public ?string $cohort = null;

    public static function canAccess(): bool
    {
        return Access::isStaff(auth()->user());
    }

    /** The register, filtered. */
    public function link(array $filters): string
    {
        if ($this->cohort) {
            $filters['cohort_id'] = $this->cohort;
        }

        return CandidateResource::getUrl('index', ['filters' => collect($filters)->map(fn ($v) => ['value' => $v])->all() + ['status' => ['value' => 'open']]]);
    }

    protected function getViewData(): array
    {
        $base = fn () => Candidate::open()->when($this->cohort, fn ($q) => $q->where('cohort_id', $this->cohort));
        $stages = Stage::live()->ordered()->get();
        $streams = ['CM' => 'CM', 'CPM' => 'CPM', 'unverified' => 'Not yet verified'];
        $matrix = [];
        foreach ($stages as $stage) {
            foreach ($streams as $key => $label) {
                $q = $base()->where('stage_id', $stage->id);
                $matrix[$stage->id][$key] = $key === 'unverified' ? $q->whereNull('stream')->count() : $q->where('stream', $key)->count();
            }
        }
        $queues = collect(CandidateResource::queues())->map(fn ($q, $key) => ['label' => $q[0], 'count' => $q[1]($base())->count(), 'url' => $this->link(['queue' => $key])]);
        $ids = $base()->pluck('id');

        return [
            'cohorts' => Cohort::ordered()->pluck('name', 'id'),
            'stages' => $stages, 'streams' => $streams, 'matrix' => $matrix, 'queues' => $queues,
            'total' => $ids->count(),
            'overdue' => CandidateAction::overdue()->whereIn('candidate_id', $ids)->with(['candidate.user', 'owner'])->orderBy('due_on')->limit(25)->get(),
            'awaiting' => CandidateEvidence::whereIn('candidate_id', $ids)->whereIn('status', ['submitted', 'supervisor_verified', 'mentor_reviewed'])->with('candidate.user')->orderBy('submitted_at')->limit(25)->get(),
            'returned' => CandidateAction::open()->whereIn('candidate_id', $ids)->where('owner_role', 'candidate')
                ->where(fn ($k) => $k->where('system_key', 'intake_return')->orWhere('system_key', 'like', 'evidence_return:%')->orWhere('system_key', 'like', 'form:%'))
                ->with('candidate.user')->orderBy('created_at')->limit(25)->get(),
            'reviews' => $base()->whereNotNull('next_review_on')->whereDate('next_review_on', '<=', today()->addDays(14))->with('user')->orderBy('next_review_on')->limit(25)->get(),
            'unassigned' => CandidateAction::open()->whereIn('candidate_id', $ids)->where(fn ($q) => $q->where('owner_role', 'unassigned')->orWhere(fn ($w) => $w->whereNull('owner_id')->whereIn('owner_role', ['mentor', 'supervisor', 'coordinator'])))
                ->with('candidate.user')->orderBy('created_at')->limit(25)->get(),
            'idps' => CandidateIdp::where('status', 'submitted')->whereIn('candidate_id', $ids)->with('candidate.user')->orderBy('submitted_at')->limit(25)->get(),
        ];
    }
}
