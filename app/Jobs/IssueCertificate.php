<?php

namespace App\Jobs;

use App\Models\Enrolment;
use App\Services\Certificates\CertificateService;
use App\Support\AlertHooks;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class IssueCertificate implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public function __construct(public int $enrolmentId) {}

    public function handle(CertificateService $certificates): void
    {
        $enrolment = Enrolment::with(['course', 'user'])->find($this->enrolmentId);
        if ($enrolment && $enrolment->completed_at && $enrolment->course->certificate_enabled) {
            $certificates->issue($enrolment);
        }
    }

    public function failed(?\Throwable $e): void
    {
        $enrolment = Enrolment::with(['course', 'user'])->find($this->enrolmentId);
        AlertHooks::raise('certificate_failed', 'No certificate for '.($enrolment?->user?->name ?? 'a learner'), [
            'The certificate for '.($enrolment?->course?->title ?? 'a programme').' could not be made. The learner did complete the programme.',
            'The details are in the log on the server.',
        ], url('/admin/certificates'), ['dedupe' => 'certificate'.$this->enrolmentId]);
    }
}
