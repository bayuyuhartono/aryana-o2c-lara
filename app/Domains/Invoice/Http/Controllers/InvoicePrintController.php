<?php

namespace App\Domains\Invoice\Http\Controllers;

use App\Domains\Invoice\Models\Invoice;
use App\Domains\Invoice\Print\BuildInvoicePrintData;
use App\Domains\Shared\Print\PrintMode;
use App\Domains\Shared\Print\PrintResponder;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class InvoicePrintController extends Controller
{
    public function __invoke(Request $request, Invoice $invoice, BuildInvoicePrintData $buildData, PrintResponder $responder): Response
    {
        return $responder->handle(
            PrintMode::fromRequest($request),
            'invoice.print-dot-matrix',
            'invoice.print-a4',
            ['doc' => $buildData->handle($invoice)],
            (string) $invoice->number,
        );
    }
}
