<?php

namespace App\Services\Certificates;

use App\Models\Certificate;

/** Fallback used until PrivySeal credentials are configured: verification via our own /verify page. */
class LocalSigner implements CertificateSigner
{
    public function sign(Certificate $certificate, string $pdfPath): array
    {
        return [
            'id' => null,
            'status' => 'local',
            'verify_url' => route('certificates.verify', $certificate->number),
        ];
    }

    public function revoke(Certificate $certificate): void {}
}
