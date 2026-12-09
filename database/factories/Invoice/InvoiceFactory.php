<?php

namespace Database\Factories\Invoice;

use App\Domains\Delivery\Models\DeliveryNote;
use App\Domains\Invoice\Enums\InvoiceDocumentStatus;
use App\Domains\Invoice\Models\Invoice;
use App\Domains\PurchaseOrder\Models\PurchaseOrder;
use Illuminate\Database\Eloquent\Factories\Attributes\UseModel;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * A draft invoice for an issued purchase order with one issued delivery note (4 units at 100,000).
 * Other states only set status and number; they do NOT touch delivery notes or order quantities.
 * To test the real flow use the actions.
 *
 * @extends Factory<Invoice>
 */
#[UseModel(Invoice::class)]
class InvoiceFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'status' => InvoiceDocumentStatus::Draft,
            'purchase_order_id' => PurchaseOrder::factory()->issued(),
            'document_date' => today()->toDateString(),
            'billing_address' => fake()->address(),
            'subtotal' => 400_000,
            'dpp' => 400_000,
            'grand_total' => 400_000,
            'amount_due' => 400_000,
        ];
    }

    public function configure(): static
    {
        return $this->afterMaking(function (Invoice $invoice): void {
            $invoice->customer_id ??= PurchaseOrder::query()->findOrFail($invoice->purchase_order_id)->customer_id;
        })->afterCreating(function (Invoice $invoice): void {
            if ($invoice->items()->exists()) {
                return;
            }

            $note = DeliveryNote::factory()->issued()->create(['purchase_order_id' => $invoice->purchase_order_id]);
            $line = $note->items()->firstOrFail();
            $invoice->deliveryNotes()->attach($note);
            $invoice->items()->create([
                'delivery_note_item_id' => $line->id,
                'purchase_order_item_id' => $line->purchase_order_item_id,
                'product_id' => $line->product_id,
                'product_code' => $line->product_code,
                'product_name' => $line->product_name,
                'quantity' => $line->quantity,
                'unit_price' => 100_000,
                'line_total' => 400_000,
            ]);
        });
    }

    public function issued(): static
    {
        return $this->withStatus(InvoiceDocumentStatus::Issued);
    }

    public function partiallyPaid(): static
    {
        return $this->withStatus(InvoiceDocumentStatus::PartiallyPaid)->state(['paid_amount' => 100_000]);
    }

    public function closed(): static
    {
        return $this->withStatus(InvoiceDocumentStatus::Closed)->state(['paid_amount' => 400_000]);
    }

    public function voided(): static
    {
        return $this->withStatus(InvoiceDocumentStatus::Voided)->state(['voided_at' => now(), 'void_reason' => 'Test']);
    }

    /**
     * Part of the amount already paid, as phase 7 will record it.
     */
    public function paid(int $amount = 100_000): static
    {
        return $this->state(['paid_amount' => $amount]);
    }

    public function dueOn(string $date): static
    {
        return $this->state(['due_date' => $date]);
    }

    private function withStatus(InvoiceDocumentStatus $status): static
    {
        return $this->state(fn (): array => [
            'status' => $status,
            'number' => 'INV-ACM/2000/01/'.fake()->unique()->numerify('####'),
            'due_date' => today()->addDays(30)->toDateString(),
            'issued_at' => now(),
        ]);
    }
}
