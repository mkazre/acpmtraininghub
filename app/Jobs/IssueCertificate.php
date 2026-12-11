<?php

namespace App\Jobs;

use App\Models\Enrolment;
use App\Services\Certificates\CertificateService;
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
}
