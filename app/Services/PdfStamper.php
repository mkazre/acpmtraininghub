<?php

namespace App\Services;

use App\Models\User;

/**
 * Stamps downloaded PDFs with the learner's identity (copy-protection traceability).
 * Uses setasign/fpdi when installed (composer require setasign/fpdi); otherwise returns null
 * and the original file is served.
 */
class PdfStamper
{
    public function stamp(string $sourcePath, User $user): ?string
    {
        if (! class_exists(\setasign\Fpdi\Fpdi::class)) {
            return null;
        }
        try {
            $pdf = new \setasign\Fpdi\Fpdi;
            $pages = $pdf->setSourceFile($sourcePath);
            $text = 'Licensed to '.$user->name.' <'.$user->email.'> · '.now()->format('Y-m-d H:i').' · ACPM Training Hub';
            for ($i = 1; $i <= $pages; $i++) {
                $tpl = $pdf->importPage($i);
                $size = $pdf->getTemplateSize($tpl);
                $pdf->AddPage($size['orientation'], [$size['width'], $size['height']]);
                $pdf->useTemplate($tpl);
                $pdf->SetFont('Helvetica', '', 7);
                $pdf->SetTextColor(120, 130, 145);
                $pdf->SetXY(8, $size['height'] - 8);
                $pdf->Cell($size['width'] - 16, 4, iconv('UTF-8', 'windows-1252//TRANSLIT', $text), 0, 0, 'C');
            }
            $out = storage_path('app/private/tmp/'.uniqid('stamped_').'.pdf');
            @mkdir(dirname($out), 0775, true);
            $pdf->Output('F', $out);

            return $out;
        } catch (\Throwable $e) {
            report($e);

            return null; // e.g. compressed PDFs unsupported by the free FPDI parser
        }
    }
}
