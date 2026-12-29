<?php

namespace App\Services\Certificates;

use App\Models\Certificate;
use App\Models\CertificateTemplate;
use App\Models\Course;
use App\Models\Enrolment;
use App\Notifications\LmsNotification;
use App\Support\IdNumber;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use SimpleSoftwareIO\QrCode\Facades\QrCode;

class CertificateService
{
    public function __construct(protected CertificateSigner $signer) {}

    public function issue(Enrolment $enrolment, bool $notify = true): Certificate
    {
        $course = $enrolment->course;
        $user = $enrolment->user;

        $certificate = Certificate::where(['user_id' => $user->id, 'course_id' => $course->id])->whereNull('revoked_at')->first()
            ?? new Certificate(['user_id' => $user->id, 'course_id' => $course->id]);

        if (! $certificate->exists) {
            $certificate->fill([
                'number' => $this->nextNumber(),
                'recipient_name' => trim($user->first_name.' '.$user->last_name) ?: $user->name,
                'course_title' => $course->title,
                'cpd_credits' => $course->cpd_credits,
                'issued_at' => $enrolment->completed_at ?? now(),
                'certificate_template_id' => $course->certificate_template_id ?? CertificateTemplate::where('is_default', true)->value('id'),
                'details' => $course->format === 'bundle' ? ['topics' => $this->topics($course)] : null,
            ]);
            $certificate->save();
        }

        $this->render($certificate);

        $signed = $this->signer->sign($certificate, $certificate->pdf_path);
        $certificate->update([
            'privyseal_id' => $signed['id'],
            'privyseal_status' => $signed['status'],
            'verify_url' => $signed['verify_url'],
        ]);

        if ($notify) {
            $user->notify(new LmsNotification('certificate_issued', [
                'subject' => 'Your certificate: '.$course->title,
                'heading' => 'Your certificate is ready',
                'lines' => [
                    'Certificate number '.$certificate->number.' for '.$course->title.' has been issued.',
                    'Anyone can verify it at '.$certificate->public_verify_url,
                ],
                'action' => ['Download certificate', route('certificates.download', $certificate)],
            ]));
        }

        return $certificate;
    }

    /** What a bundle certificate lists: each programme's topic, CPD activity code and hours, in the bundle's order. */
    public function topics(Course $bundle): array
    {
        return $bundle->bundledCourses()->get()->map(fn ($c) => [
            'title' => $c->title, 'topic' => $c->pivot->label ?: ($c->summary ?: $c->title), 'code' => $c->cpd_activity_code, 'cpd' => (float) $c->cpd_credits,
        ])->values()->all();
    }

    public function nextNumber(): string
    {
        $prefix = setting('certificate_prefix', 'ACPM');
        do {
            $n = $prefix.'-'.now()->format('Y').'-'.strtoupper(Str::random(6));
        } while (Certificate::where('number', $n)->exists());

        return $n;
    }

    public function render(Certificate $certificate): string
    {
        $template = $certificate->template ?? CertificateTemplate::where('is_default', true)->first();
        $html = $this->html($certificate, $template);

        $pdf = Pdf::loadHTML($html)->setPaper('a4', $template?->orientation ?? 'landscape');
        $path = 'certificates/'.$certificate->number.'.pdf';
        Storage::disk('local')->put($path, $pdf->output());
        $certificate->forceFill(['pdf_path' => $path])->save();

        return $path;
    }

    public function html(Certificate $certificate, ?CertificateTemplate $template, bool $forPreview = false): string
    {
        $verifyUrl = route('certificates.verify', $certificate->number);
        $qr = 'data:image/svg+xml;base64,'.base64_encode((string) QrCode::format('svg')->size(300)->margin(0)->generate($verifyUrl));
        $values = [
            'recipient_name' => $certificate->recipient_name,
            'course_title' => $certificate->course_title,
            'issued_date' => 'Completed '.$certificate->issued_at->format('j F Y'),
            'completed_date' => $certificate->issued_at->format('j F Y'),
            'cpd_credits' => rtrim(rtrim(number_format($certificate->cpd_credits, 2), '0'), '.').' CPD credits',
            'number' => 'Certificate no. '.$certificate->number,
            'verify_url' => 'Verify at '.$verifyUrl,
            'facilitator' => $certificate->course?->facilitator?->name,
            'member_no' => $certificate->user?->member_no ? 'Member no. '.$certificate->user->member_no : '',
            'council' => (string) $certificate->user?->council,
            'council_reg_no' => $certificate->user?->council_reg_no ? 'Registration no. '.$certificate->user->council_reg_no : '',
            'cpd_details' => collect($certificate->course?->cpdDetails(true) ?? [])->map(fn ($r) => $r['label'].': '.$r['value'])->implode("\n"),
            'topics' => collect($certificate->details['topics'] ?? [])->map(fn ($t, $i) => ($i + 1).'. '.implode(' · ', array_filter([$t['topic'] ?? null, $t['code'] ?? null, isset($t['cpd']) && $t['cpd'] > 0 ? rtrim(rtrim(number_format((float) $t['cpd'], 2), '0'), '.').' CPD credits' : null])))->implode("\n"),
        ];

        // Read only when the design asks for it
        if (array_intersect(['id_number', 'id_number_masked'], array_column($template?->fields ?: [], 'key')) && $id = $certificate->user?->idNumber()) {
            $values += ['id_number' => 'ID no. '.$id, 'id_number_masked' => 'ID no. '.str_replace('•', '*', IdNumber::mask($id))];
        }

        $bg = null;
        if ($template?->background && Storage::disk('public')->exists($template->background)) {
            $bg = 'data:'.Storage::disk('public')->mimeType($template->background).';base64,'.base64_encode(Storage::disk('public')->get($template->background));
        }
        $logoPath = public_path('images/acpm-training-hub-logo.png');
        $logo = file_exists($logoPath) ? 'data:image/png;base64,'.base64_encode(file_get_contents($logoPath)) : null;

        return view('certificates.pdf', [
            'certificate' => $certificate,
            'fields' => $template?->fields ?: CertificateTemplate::defaultFields(),
            'values' => $values,
            'qr' => $qr,
            'background' => $bg,
            'logo' => $logo,
            'landscape' => ($template?->orientation ?? 'landscape') === 'landscape',
            'preview' => $forPreview,
        ])->render();
    }

    public function revoke(Certificate $certificate, ?string $reason = null): void
    {
        $certificate->update(['revoked_at' => now(), 'revoked_reason' => $reason]);
        $this->signer->revoke($certificate);
    }
}
