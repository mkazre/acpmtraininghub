<?php

namespace App\Services\Candidacy;

use App\Models\Candidacy\Competency;
use App\Models\Candidate;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use ZipArchive;

/**
 * The candidate readiness pack: one PDF with the case summary, form versions, intake answers, development plans,
 * evidence index with revisions and sign-offs, logbook entries, Council correspondence and history, plus every file, in one ZIP.
 */
class ReadinessPack
{
    public function __construct(private Progress $progress) {}

    public function pdf(Candidate $c): string
    {
        $c->loadMissing(['user', 'cohort', 'stage', 'route', 'mentor', 'supervisor', 'coordinator', 'intake.form', 'idps.actions', 'evidence.revisions', 'evidence.reviews.reviewer', 'councilRecords', 'submissions.form', 'submissions.candidacyForm']);

        return Pdf::loadView('candidacy.pack-pdf', [
            'c' => $c,
            'summary' => $this->progress->summary($c),
            'timeline' => $this->progress->timeline($c),
            'competencies' => Competency::ordered()->get()->keyBy('id'),
            'events' => $c->events()->with('user')->oldest('id')->get(),
            'generated' => now(),
        ])->setPaper('a4')->output();
    }

    /** Builds the ZIP and returns its path. The caller deletes it after sending. */
    public function zip(Candidate $c): string
    {
        $path = storage_path('app/tmp/pack-'.Str::random(24).'.zip');
        @mkdir(dirname($path), 0775, true);
        $zip = new ZipArchive;
        $zip->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE);
        $zip->addFromString($c->reference.' readiness pack.pdf', $this->pdf($c));

        $add = function (string $folder, array $files) use ($zip) {
            foreach ($files as $meta) {
                if (empty($meta['path']) || ! Storage::disk('local')->exists($meta['path'])) {
                    continue;
                }
                $name = preg_replace('/[^\w.\- ()]+/u', '_', (string) ($meta['name'] ?? basename($meta['path'])));
                $zip->addFromString($folder.'/'.$name, (string) Storage::disk('local')->get($meta['path']));
            }
        };
        foreach ($c->submissions as $s) {
            $label = $s->candidacyForm?->reference ?: Str::limit($s->form?->name ?? 'Form', 30, '');
            $add('Forms/'.preg_replace('/[^\w\- ]+/u', '', $label).' '.$s->created_at->format('Y-m-d').' #'.$s->id, (array) $s->files);
        }
        foreach ($c->evidence as $e) {
            $add('Evidence/'.$e->id.' '.preg_replace('/[^\w\- ]+/u', '', Str::limit($e->title, 50, '')), (array) $e->files);
        }
        foreach ($c->councilRecords as $r) {
            $add('Council/'.$r->occurred_on->format('Y-m-d').' '.$r->kind.' #'.$r->id, (array) $r->files);
        }
        $zip->close();

        return $path;
    }
}
