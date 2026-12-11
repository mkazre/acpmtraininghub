<?php

namespace App\Services\Certificates;

use App\Models\Certificate;

interface CertificateSigner
{
    /**
     * Register/seal the certificate with the verification provider.
     * Returns ['id' => provider id, 'status' => string, 'verify_url' => ?string].
     */
    public function sign(Certificate $certificate, string $pdfPath): array;

    public function revoke(Certificate $certificate): void;
}
