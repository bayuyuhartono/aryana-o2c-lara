<?php

namespace App\Domains\PurchaseOrder\Http\Controllers;

use App\Domains\PurchaseOrder\Actions\ConvertQuotationToPurchaseOrder;
use App\Domains\PurchaseOrder\Enums\PurchaseOrderStatus;
use App\Domains\PurchaseOrder\Models\PurchaseOrder;
use App\Domains\Quotation\Models\Quotation;
use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class QuotationPurchaseOrderController extends Controller
{
    public function store(Request $request, Quotation $quotation, ConvertQuotationToPurchaseOrder $convert): RedirectResponse
    {
        $purchaseOrder = $convert->handle($quotation, $request->user());

        return redirect()->route('purchase-orders.show', $purchaseOrder)
            ->with('success', __('A purchase order draft has been created from the quotation.'));
    }

    public function show(Quotation $quotation): RedirectResponse
    {
        $purchaseOrder = PurchaseOrder::query()
            ->where('quotation_id', $quotation->id)
            ->where('status', '!=', PurchaseOrderStatus::Voided)
            ->firstOrFail();

        return redirect()->route('purchase-orders.show', $purchaseOrder);
    }
}
