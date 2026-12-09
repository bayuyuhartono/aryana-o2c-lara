<?php

namespace App\Domains\Delivery\Http\Controllers;

use App\Domains\Delivery\Models\DeliveryNote;
use App\Domains\Delivery\Print\BuildDeliveryNotePrintData;
use App\Domains\Shared\Print\PrintMode;
use App\Domains\Shared\Print\PrintResponder;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class DeliveryNotePrintController extends Controller
{
    public function __invoke(Request $request, DeliveryNote $deliveryNote, BuildDeliveryNotePrintData $buildData, PrintResponder $responder): Response
    {
        return $responder->handle(
            PrintMode::fromRequest($request),
            'delivery-note.print-dot-matrix',
            'delivery-note.print-a4',
            ['doc' => $buildData->handle($deliveryNote)],
            (string) $deliveryNote->number,
        );
    }
}
