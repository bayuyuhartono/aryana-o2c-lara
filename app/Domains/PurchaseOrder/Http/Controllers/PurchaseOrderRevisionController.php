<?php

namespace App\Domains\PurchaseOrder\Http\Controllers;

use App\Domains\PurchaseOrder\Actions\RevisePurchaseOrder;
use App\Domains\PurchaseOrder\Enums\PurchaseOrderStatus;
use App\Domains\PurchaseOrder\Http\Requests\RevisePurchaseOrderRequest;
use App\Domains\PurchaseOrder\Models\PurchaseOrder;
use App\Domains\PurchaseOrder\Models\PurchaseOrderRevision;
use App\Domains\Shared\Exceptions\InvalidStatusTransition;
use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class PurchaseOrderRevisionController extends Controller
{
    use BuildsPurchaseOrderForm;

    public function create(Request $request, PurchaseOrder $purchaseOrder): View|RedirectResponse
    {
        if ($purchaseOrder->status !== PurchaseOrderStatus::Issued) {
            return redirect()->route('purchase-orders.show', $purchaseOrder)
                ->with('error', InvalidStatusTransition::notRevisable($purchaseOrder->status)->getMessage());
        }

        return view('purchase-order.revise', [
            ...$this->formData($purchaseOrder, $request->user()),
            'syncSkipped' => $purchaseOrder->items()->where('sync_bom_to_master', true)->exists()
                && ! $request->user()->can('material.sync_master'),
        ]);
    }

    public function store(RevisePurchaseOrderRequest $request, PurchaseOrder $purchaseOrder, RevisePurchaseOrder $revise): RedirectResponse
    {
        try {
            $revised = $revise->handle($purchaseOrder, $request->orderData(), $request->validated('reason'), $request->user());
        } catch (InvalidStatusTransition $exception) {
            return redirect()->route('purchase-orders.show', $purchaseOrder)->with('error', $exception->getMessage());
        }

        return redirect()->route('purchase-orders.show', $revised)
            ->with('success', __('Purchase order revised to :number.', ['number' => $revised->display_number]));
    }

    public function show(PurchaseOrder $purchaseOrder, PurchaseOrderRevision $revision): View
    {
        return view('purchase-order.revision', [
            'purchaseOrder' => $purchaseOrder,
            'revision' => $revision->load('revisedBy'),
        ]);
    }
}
