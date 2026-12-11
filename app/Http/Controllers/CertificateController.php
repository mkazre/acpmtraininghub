<?php

namespace App\Http\Controllers;

use App\Models\Certificate;
use App\Services\Certificates\CertificateService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

class CertificateController extends Controller
{
    public function lookup(Request $request)
    {
        if ($n = trim((string) $request->query('number'))) {
            return redirect()->route('certificates.verify', strtoupper($n));
        }

        return view('certificates.lookup');
    }

    public function verify(string $number)
    {
        $certificate = Certificate::with('course.facilitator')->where('number', strtoupper($number))->first();

        return response()->view('certificates.verify', ['certificate' => $certificate, 'number' => strtoupper($number)], $certificate ? 200 : 404);
    }

    public function download(Request $request, Certificate $certificate, CertificateService $service)
    {
        $u = $request->user();
        abort_unless($certificate->user_id === $u->id || $u->hasAnyRole(['admin', 'editor']) || $u->ledGroups()->whereHas('members', fn ($q) => $q->whereKey($certificate->user_id))->exists(), 403);
        abort_if($certificate->revoked_at && ! $u->hasRole('admin'), 410, 'This certificate has been revoked.');

        if (! $certificate->pdf_path || ! Storage::disk('local')->exists($certificate->pdf_path)) {
            $service->render($certificate);
        }

        return Storage::disk('local')->download($certificate->pdf_path, 'ACPM certificate '.$certificate->number.'.pdf');
    }
}
