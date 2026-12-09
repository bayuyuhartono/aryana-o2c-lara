<?php

namespace App\Domains\Shared\Print;

use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Response;

/**
 * Renders one document in the requested mode from the same data: the dot matrix HTML page (which
 * opens the print dialog itself) or an A4 PDF streamed inline. The two views are separate, the data
 * is built once by the document's presenter.
 */
class PrintResponder
{
    /**
     * @param  array<string, mixed>  $data
     */
    public function handle(PrintMode $mode, string $dotMatrixView, string $a4View, array $data, string $documentNumber): Response
    {
        if ($mode === PrintMode::A4) {
            return Pdf::loadView($a4View, $data)
                ->setPaper('a4', 'portrait')
                ->stream(self::filename($documentNumber));
        }

        return response(view($dotMatrixView, $data)->render(), 200, ['Content-Type' => 'text/html; charset=UTF-8']);
    }

    /**
     * SJ-ACM/2026/12/001 → SJ-ACM-2026-12-001.pdf
     */
    public static function filename(string $documentNumber): string
    {
        return str_replace('/', '-', $documentNumber).'.pdf';
    }
}
