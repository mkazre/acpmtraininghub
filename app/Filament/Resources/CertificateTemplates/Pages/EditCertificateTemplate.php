<?php

namespace App\Filament\Resources\CertificateTemplates\Pages;

use App\Filament\Resources\CertificateTemplates\CertificateTemplateResource;
use App\Models\Certificate;
use App\Models\CertificateTemplate;
use App\Services\Certificates\CertificateService;
use Barryvdh\DomPDF\Facade\Pdf;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;
use Filament\Support\Icons\Heroicon;

class EditCertificateTemplate extends EditRecord
{
    protected static string $resource = CertificateTemplateResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('preview')->label('Preview PDF')->icon(Heroicon::OutlinedDocumentMagnifyingGlass)->color('gray')
                ->action(function (CertificateService $svc) {
                    $this->save(shouldRedirect: false, shouldSendSavedNotification: false);
                    $tpl = $this->record->fresh();

                    return response()->streamDownload(fn () => print (static::previewPdf($tpl, $svc)), 'certificate-preview.pdf');
                }),
            DeleteAction::make(),
        ];
    }

    public static function previewPdf(CertificateTemplate $tpl, CertificateService $svc): string
    {
        $cert = new Certificate([
            'number' => 'ACPM-'.now()->year.'-000123',
            'recipient_name' => '[Learner name]',
            'course_title' => '[Programme title]',
            'cpd_credits' => 3,
            'issued_at' => now(),
        ]);

        return Pdf::loadHTML($svc->html($cert, $tpl, true))->setPaper('a4', $tpl->orientation ?? 'landscape')->output();
    }

    protected function afterSave(): void
    {
        if ($this->record->is_default) {
            CertificateTemplate::whereKeyNot($this->record->id)->update(['is_default' => false]);
        }
    }
}
