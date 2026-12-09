<?php

namespace App\Domains\Invoice\Actions;

use App\Domains\Invoice\Enums\InvoiceDocumentStatus;
use App\Domains\Invoice\Models\Invoice;
use App\Domains\PurchaseOrder\Enums\PurchaseOrderStatus;
use App\Domains\PurchaseOrder\Models\PurchaseOrder;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class CreateInvoiceDraft
{
    public function __construct(private SaveInvoiceDraft $saveDraft) {}

    /**
     * @param  array<string, mixed>  $data  See SaveInvoiceDraft. billing_address defaults to the customer's.
     *
     * @throws ValidationException when the order is not issued or the delivery notes cannot be billed.
     */
    public function handle(PurchaseOrder $purchaseOrder, array $data, User $actor): Invoice
    {
        return DB::transaction(function () use ($purchaseOrder, $data, $actor): Invoice {
            $order = PurchaseOrder::query()->findOrFail($purchaseOrder->getKey());

            if ($order->status !== PurchaseOrderStatus::Issued) {
                throw ValidationException::withMessages(['purchase_order' => __('Invoices can only be made for an issued purchase order.')]);
            }

            $invoice = new Invoice;
            $invoice->forceFill([
                'status' => InvoiceDocumentStatus::Draft,
                'purchase_order_id' => $order->id,
                'customer_id' => $order->customer_id,
                'created_by' => $actor->id,
            ]);

            $data['billing_address'] = filled($data['billing_address'] ?? null) ? $data['billing_address'] : $order->customer->billing_address;
            $data['document_date'] ??= today()->toDateString();

            return $this->saveDraft->handle($invoice, $order, $data);
        });
    }
}
