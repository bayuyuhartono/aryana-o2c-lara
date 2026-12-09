<?php

namespace App\Domains\Invoice\Actions;

use App\Domains\Delivery\Enums\InvoiceStatus as DeliveryInvoiceStatus;
use App\Domains\Delivery\Models\DeliveryNote;
use App\Domains\Invoice\Enums\InvoiceDocumentStatus;
use App\Domains\Invoice\Models\Invoice;
use App\Domains\PurchaseOrder\Enums\PurchaseOrderStatus;
use App\Domains\PurchaseOrder\Models\PurchaseOrder;
use App\Domains\Shared\Actions\GenerateDocumentNumber;
use App\Domains\Shared\Enums\DocumentType;
use App\Domains\Shared\Exceptions\InvalidStatusTransition;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

class IssueInvoice
{
    public function __construct(
        private TransitionInvoice $transition,
        private CheckDeliveryNoteEligibility $eligibility,
        private BuildInvoiceLines $buildLines,
        private CalculateInvoiceTotals $calculateTotals,
        private GenerateDocumentNumber $generateNumber,
        private ResolveInvoicePaymentStatus $resolveStatus,
    ) {}

    /**
     * The binding checks run here, inside the locks: the order is issued, every delivery note is
     * still issued and on no other active invoice. Lines and totals are rebuilt from the current
     * data and frozen. A failure uses no number.
     *
     * @throws InvalidStatusTransition
     * @throws ValidationException
     */
    public function handle(Invoice $invoice, User $actor): Invoice
    {
        return $this->transition->handle($invoice, InvoiceDocumentStatus::Issued, DeliveryInvoiceStatus::Invoiced, function (Invoice $locked, PurchaseOrder $purchaseOrder, Collection $notes) use ($actor): void {
            // Closed and PartiallyPaid may move back to Issued, but only through payments, never by issuing.
            if ($locked->status !== InvoiceDocumentStatus::Draft) {
                throw InvalidStatusTransition::between($locked->status, InvoiceDocumentStatus::Issued);
            }

            if ($purchaseOrder->status !== PurchaseOrderStatus::Issued) {
                throw ValidationException::withMessages(['purchase_order' => __('Invoices can only be issued for an issued purchase order.')]);
            }

            if ($notes->isEmpty()) {
                throw ValidationException::withMessages(['delivery_note_ids' => __('Choose at least one delivery note.')]);
            }

            $errors = [];

            foreach ($this->eligibility->handle($purchaseOrder, $notes, $locked->id) as $id => $message) {
                $errors['delivery_note_ids.'.$notes->values()->search(fn (DeliveryNote $note): bool => $note->id === $id)] = $message;
            }

            if ($errors !== []) {
                throw ValidationException::withMessages($errors);
            }

            $locked->items()->delete();
            $locked->items()->createMany($this->buildLines->handle($purchaseOrder, $notes));
            $this->calculateTotals->handle($locked, $purchaseOrder);

            $locked->forceFill([
                'payment_term_days' => $purchaseOrder->payment_term_days,
                'due_date' => $locked->document_date->copy()->addDays($purchaseOrder->payment_term_days ?? 0),
                'customer_snapshot' => $locked->customer->only([
                    'code', 'company_name', 'npwp', 'pic_name', 'pic_phone', 'pic_email', 'shipping_address', 'billing_address',
                ]),
                'number' => $this->generateNumber->handle(DocumentType::Invoice, $locked->document_date),
                'issued_at' => now(),
                'issued_by' => $actor->id,
            ]);
        }, $actor, fn (Invoice $locked): InvoiceDocumentStatus => $this->resolveStatus->handle($locked->paid_amount, $locked->amount_due));
    }
}
