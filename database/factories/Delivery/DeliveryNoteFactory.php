<?php

namespace Database\Factories\Delivery;

use App\Domains\Delivery\Enums\DeliveryNoteStatus;
use App\Domains\Delivery\Enums\InvoiceStatus;
use App\Domains\Delivery\Models\DeliveryNote;
use App\Domains\PurchaseOrder\Models\PurchaseOrder;
use Illuminate\Database\Eloquent\Factories\Attributes\UseModel;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * A draft delivery note for an issued purchase order, with one line for 4 units of its first line.
 * Non-draft states only set status and number; they do NOT update the order's delivered quantities.
 * To test the real flow use the actions.
 *
 * @extends Factory<DeliveryNote>
 */
#[UseModel(DeliveryNote::class)]
class DeliveryNoteFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'status' => DeliveryNoteStatus::Draft,
            'purchase_order_id' => PurchaseOrder::factory()->issued(),
            'document_date' => today()->toDateString(),
            'shipping_address' => fake()->address(),
        ];
    }

    public function configure(): static
    {
        return $this->afterMaking(function (DeliveryNote $note): void {
            if ($note->customer_id === null) {
                $note->customer_id = PurchaseOrder::query()->findOrFail($note->purchase_order_id)->customer_id;
            }
        })->afterCreating(function (DeliveryNote $note): void {
            if ($note->items()->exists()) {
                return;
            }

            $line = PurchaseOrder::query()->findOrFail($note->purchase_order_id)->items()->firstOrFail();

            $note->items()->create([
                'purchase_order_item_id' => $line->id,
                'product_id' => $line->product_id,
                'product_code' => $line->product_code,
                'product_name' => $line->product_name,
                'quantity' => 4,
            ]);
        });
    }

    public function issued(): static
    {
        return $this->withStatus(DeliveryNoteStatus::Issued);
    }

    public function voided(): static
    {
        return $this->withStatus(DeliveryNoteStatus::Voided)->state(['voided_at' => now(), 'void_reason' => 'Test']);
    }

    public function invoiced(): static
    {
        return $this->state(['invoice_status' => InvoiceStatus::Invoiced]);
    }

    private function withStatus(DeliveryNoteStatus $status): static
    {
        return $this->state(fn (): array => [
            'status' => $status,
            'number' => 'SJ-ACM/2000/01/'.fake()->unique()->numerify('####'),
            'issued_at' => now(),
        ]);
    }
}
