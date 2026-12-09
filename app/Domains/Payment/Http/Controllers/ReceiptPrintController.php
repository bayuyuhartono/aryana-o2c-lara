<?php

namespace App\Domains\Payment\Http\Controllers;

use App\Domains\Payment\Models\Payment;
use App\Domains\Payment\Print\BuildReceiptPrintData;
use App\Domains\Shared\Print\PrintMode;
use App\Domains\Shared\Print\PrintResponder;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class ReceiptPrintController extends Controller
{
    public function __invoke(Request $request, Payment $payment, BuildReceiptPrintData $buildData, PrintResponder $responder): Response
    {
        return $responder->handle(
            PrintMode::fromRequest($request),
            'payment.receipt-dot-matrix',
            'payment.receipt-a4',
            ['doc' => $buildData->handle($payment)],
            (string) $payment->receipt_number,
        );
    }
}
