<?php

namespace App\Services\Certificates;

use App\Models\Certificate;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;

/**
 * PrivySeal driver.
 *
 * IMPORTANT: the request/response shapes below are placeholders. Replace the endpoint paths
 * and field names once ACPM supplies the PrivySeal API documentation (HANDOVER §6).
 * Configure PRIVYSEAL_BASE_URL and PRIVYSEAL_API_KEY in .env and set CERTIFICATE_SIGNER=privyseal.
 */
class PrivySealSigner implements CertificateSigner
{
    public function __construct(protected string $baseUrl, protected string $apiKey) {}

    public function sign(Certificate $certificate, string $pdfPath): array
    {
        try {
            $res = Http::withToken($this->apiKey)
                ->attach('document', Storage::disk('local')->get($pdfPath), $certificate->number.'.pdf')
                ->post(rtrim($this->baseUrl, '/').'/documents', [
                    'reference' => $certificate->number,
                    'recipient_name' => $certificate->recipient_name,
                    'recipient_email' => $certificate->user?->email,
                    'title' => $certificate->course_title,
                    'issued_at' => $certificate->issued_at->toIso8601String(),
                ])->throw()->json();

            return [
                'id' => $res['id'] ?? null,
                'status' => $res['status'] ?? 'sealed',
                'verify_url' => $res['verify_url'] ?? route('certificates.verify', $certificate->number),
            ];
        } catch (\Throwable $e) {
            Log::error('PrivySeal signing failed', ['certificate' => $certificate->number, 'error' => $e->getMessage()]);

            return ['id' => null, 'status' => 'failed', 'verify_url' => route('certificates.verify', $certificate->number)];
        }
    }

    public function revoke(Certificate $certificate): void
    {
        if (! $certificate->privyseal_id) {
            return;
        }
        try {
            Http::withToken($this->apiKey)
                ->post(rtrim($this->baseUrl, '/').'/documents/'.$certificate->privyseal_id.'/revoke')
                ->throw();
        } catch (\Throwable $e) {
            Log::error('PrivySeal revoke failed', ['certificate' => $certificate->number, 'error' => $e->getMessage()]);
        }
    }
}
