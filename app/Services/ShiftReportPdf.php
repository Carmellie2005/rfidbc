<?php

namespace App\Services;

use App\Models\ShiftReport;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Support\Facades\File;

class ShiftReportPdf
{
    public function render(ShiftReport $report): string
    {
        File::ensureDirectoryExists(storage_path('fonts'));
        $pdf = Pdf::loadView('system.reports.turnover.pdf', [
            'report' => $report,
            'data' => $report->snapshot,
        ])->setPaper([0, 0, 595.28, 841.89])->setOption('isFontSubsettingEnabled', true);

        $pdf->render();
        $dompdf = $pdf->getDomPDF();
        $dompdf->getCanvas()->page_text(72.5, 775, 'Page {PAGE_NUM} of {PAGE_COUNT}',
            $dompdf->getFontMetrics()->getFont('Calibri'), 9);

        return base64_encode($pdf->output());
    }
}
