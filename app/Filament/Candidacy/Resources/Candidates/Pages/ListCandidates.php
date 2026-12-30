<?php

namespace App\Filament\Candidacy\Resources\Candidates\Pages;

use App\Filament\Candidacy\Resources\Candidates\CandidateResource;
use App\Services\Candidacy\Progress;
use Filament\Actions\Action;
use Filament\Resources\Pages\ListRecords;
use Filament\Support\Icons\Heroicon;

class ListCandidates extends ListRecords
{
    protected static string $resource = CandidateResource::class;

    protected function getHeaderActions(): array
    {
        return [
            // The filtered register, with a timestamp, so totals can be checked against the rows
            Action::make('export')->label('Export filtered register')->icon(Heroicon::OutlinedArrowDownTray)->color('gray')
                ->action(function () {
                    $progress = app(Progress::class);
                    $rows = $this->getFilteredTableQuery()->with(['user', 'cohort', 'stage', 'mentor', 'supervisor', 'route'])->get();
                    $stamp = now();

                    return response()->streamDownload(function () use ($rows, $progress, $stamp) {
                        $o = fopen('php://output', 'w');
                        fputcsv($o, ['Candidate register exported '.$stamp->format('Y-m-d H:i:s T'), count($rows).' candidates']);
                        fputcsv($o, ['Reference', 'Name', 'Email', 'Cohort', 'Stream (verified)', 'Stream (stated)', 'Council status (verified)', 'Council status (stated)', 'Route',
                            'Stage', 'Case status', 'Blocker', 'Next action', 'Action owner', 'Due', 'Date source', 'Overdue', 'Mentor', 'Workplace supervisor', 'Employer',
                            'Coverage verified', 'Coverage assigned', 'Verified hours', 'Last activity', 'Next review', 'Council outcome']);
                        foreach ($rows as $c) {
                            $next = $progress->nextAction($c);
                            $cov = $progress->coverage($c);
                            fputcsv($o, [$c->reference, $c->user?->name, $c->user?->email, $c->cohort?->name, $c->stream, $c->stream_claimed, $c->council_status, $c->council_status_claimed,
                                $c->route?->title, $c->stage?->title, $c->status, $c->blocker, $next?->title, $next?->ownerLabel(), $next?->due_on?->toDateString(), $next?->due_source,
                                $next?->isOverdue() ? 'Yes' : 'No', $c->mentor?->name, $c->supervisor?->name, $c->employer, $cov['verified'], $cov['assigned'],
                                $progress->hours($c)['verified'], $c->last_activity_at?->toDateTimeString(), $c->next_review_on?->toDateString(), $c->outcome]);
                        }
                    }, 'candidate-register-'.$stamp->format('Y-m-d-His').'.csv', ['Content-Type' => 'text/csv']);
                }),
        ];
    }
}
