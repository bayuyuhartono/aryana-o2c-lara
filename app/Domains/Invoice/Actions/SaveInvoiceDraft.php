<?php

namespace App\Domains\Invoice\Actions;

use App\Domains\Delivery\Models\DeliveryNote;
use App\Domains\Invoice\Models\Invoice;
use App\Domains\PurchaseOrder\Models\PurchaseOrder;
use Illuminate\Support\Arr;
use Illuminate\Validation\ValidationException;

/**
 * Shared by create and update. The lines are rebuilt from the chosen delivery notes every time; a
 * draft reserves nothing, so the binding check is at issue. Call it in a transaction.
 */
class SaveInvoiceDraft
{
    public function __construct(
        private CheckDeliveryNoteEligibility $eligibility,
        private BuildInvoiceLines $buildLines,
        private CalculateInvoiceTotals $calculateTotals,
    ) {}

    /**
     * @param  array<string, mixed>  $data  document_date, billing_address, notes and delivery_note_ids.
     *
     * @throws ValidationException on delivery_note_ids.{i}.
     */
    public function handle(Invoice $invoice, PurchaseOrder $purchaseOrder, array $data): Invoice
    {
        $ids = array_values(array_unique(array_map('intval', $data['delivery_note_ids'] ?? [])));
        $notes = DeliveryNote::query()->whereKey($ids)->get()->keyBy('id');
        $errors = [];

        if ($ids === []) {
            $errors['delivery_note_ids'] = __('Choose at least one delivery note.');
        }

        $problems = $this->eligibility->handle($purchaseOrder, $notes, $invoice->exists ? $invoice->getKey() : null);

        foreach ($ids as $index => $id) {
            if (! $notes->has($id)) {
                $errors["delivery_note_ids.{$index}"] = __('This delivery note does not exist.');
            } elseif (isset($problems[$id])) {
                $errors["delivery_note_ids.{$index}"] = $problems[$id];
            }
        }

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        $invoice->fill(Arr::only($data, $invoice->getFillable()));
        $invoice->forceFill(['payment_term_days' => $purchaseOrder->payment_term_days])->save();
        $invoice->deliveryNotes()->sync($ids);
        $invoice->items()->delete();
        $invoice->items()->createMany($this->buildLines->handle($purchaseOrder, $notes));
        $this->calculateTotals->handle($invoice, $purchaseOrder)->save();

        return $invoice;
    }
}
