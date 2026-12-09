<?php

namespace Database\Factories\PurchaseOrder;

use App\Domains\Customer\Models\Customer;
use App\Domains\Product\Models\Product;
use App\Domains\PurchaseOrder\Enums\PurchaseOrderStatus;
use App\Domains\PurchaseOrder\Models\PurchaseOrder;
use Illuminate\Database\Eloquent\Factories\Attributes\UseModel;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * An order with one line of 10 x 100,000 and no BOM. Non-draft states set number and status
 * directly; to test issuing behaviour use the actions.
 *
 * @extends Factory<PurchaseOrder>
 */
#[UseModel(PurchaseOrder::class)]
class PurchaseOrderFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'status' => PurchaseOrderStatus::Draft,
            'customer_id' => Customer::factory(),
            'document_date' => today()->toDateString(),
            'apply_vat' => false,
            'apply_income_tax23' => false,
            'subtotal' => 1_000_000,
            'tax_base' => 1_000_000,
            'grand_total' => 1_000_000,
            'amount_due' => 1_000_000,
        ];
    }

    public function configure(): static
    {
        return $this->afterCreating(function (PurchaseOrder $purchaseOrder): void {
            $product = Product::factory()->create();

            $purchaseOrder->items()->create([
                'product_id' => $product->id,
                'product_code' => $product->code,
                'product_name' => $product->name,
                'quantity' => 10,
                'unit_price' => 100_000,
                'line_subtotal' => 1_000_000,
                'position' => 1,
            ]);
        });
    }

    public function issued(): static
    {
        return $this->withStatus(PurchaseOrderStatus::Issued);
    }

    public function closed(): static
    {
        return $this->withStatus(PurchaseOrderStatus::Closed);
    }

    public function voided(): static
    {
        return $this->withStatus(PurchaseOrderStatus::Voided)->state(['voided_at' => now(), 'void_reason' => 'Test']);
    }

    /**
     * Delivered and invoiced quantities on the line, as phases 5 and 6 will fill them.
     */
    public function withProgress(int $delivered = 0, int $invoiced = 0): static
    {
        return $this->afterCreating(function (PurchaseOrder $purchaseOrder) use ($delivered, $invoiced): void {
            $purchaseOrder->items()->firstOrFail()
                ->forceFill(['delivered_quantity' => $delivered, 'invoiced_quantity' => $invoiced])
                ->save();
        });
    }

    private function withStatus(PurchaseOrderStatus $status): static
    {
        return $this->state(fn (): array => [
            'status' => $status,
            'number' => 'PO-ACM/2000/01/'.fake()->unique()->numerify('####'),
            'issued_at' => now(),
        ]);
    }
}
