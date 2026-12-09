<?php

namespace App\Domains\PurchaseOrder\Actions;

use App\Domains\PurchaseOrder\Enums\PurchaseOrderStatus;
use App\Domains\PurchaseOrder\Models\PurchaseOrder;
use App\Domains\PurchaseOrder\Models\PurchaseOrderItem;
use App\Domains\PurchaseOrder\Models\PurchaseOrderItemMaterial;
use App\Domains\Shared\Exceptions\InvalidStatusTransition;
use App\Domains\Shared\Support\AuditLog;
use App\Models\User;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Change an issued order: the superseded version is stored first, lines are updated in place and
 * the revision number goes up. Customer, document date and number never change.
 */
class RevisePurchaseOrder
{
    private const array HEADER = [
        'customer_po_number', 'payment_term_days', 'payment_terms_note', 'notes',
        'discount_type', 'discount_value', 'apply_vat', 'apply_income_tax23',
    ];

    public function __construct(
        private SavePurchaseOrderDraft $saveDraft,
        private WritePurchaseOrderItems $writeItems,
        private CalculatePurchaseOrderTotals $calculateTotals,
        private SyncPurchaseOrderToMasterData $syncToMasterData,
        private ResolveDeliveryStatus $resolveDeliveryStatus,
        private ResolvePurchaseOrderClosure $resolveClosure,
    ) {}

    /**
     * @param  array<string, mixed>  $data  Header fields plus "items" (see WritePurchaseOrderItems).
     *
     * @throws InvalidStatusTransition when the order is not issued.
     * @throws ValidationException
     */
    public function handle(PurchaseOrder $purchaseOrder, array $data, string $reason, User $actor): PurchaseOrder
    {
        if (blank($reason)) {
            throw ValidationException::withMessages(['reason' => __('A reason is required to revise an order.')]);
        }

        return DB::transaction(function () use ($purchaseOrder, $data, $reason, $actor): PurchaseOrder {
            $locked = PurchaseOrder::query()->lockForUpdate()->findOrFail($purchaseOrder->getKey());

            if ($locked->status !== PurchaseOrderStatus::Issued) {
                throw InvalidStatusTransition::notRevisable($locked->status);
            }

            $before = $this->content($locked);
            $snapshot = $this->snapshot($locked);

            $this->ensureItemRules($locked, array_values($data['items'] ?? []));
            $this->saveDraft->fillHeader($locked, Arr::only($data, self::HEADER));
            $this->ensureLockedHeader($locked);
            $locked->save();

            $this->writeItems->handle($locked, $data['items'] ?? [], $actor);
            $this->calculateTotals->handle($locked)->save();
            // Read back so both sides are normalised by the same casts.
            $after = $this->content($locked->refresh());
            $previousDeliveryStatus = $locked->delivery_status;

            $this->ensureDiscountRange($locked);

            if ($before === $after) {
                throw ValidationException::withMessages(['items' => __('Nothing was changed, so no revision was created.')]);
            }

            $locked->revisions()->create([
                'revision' => $locked->revision,
                'snapshot' => $snapshot,
                'reason' => trim($reason),
                'revised_by' => $actor->id,
                'revised_at' => now(),
            ]);
            $locked->forceFill(['revision' => $locked->revision + 1])->saveQuietly();

            // Quantities or lines may have changed, so what was delivered may now be more or less than ordered.
            $deliveryStatus = $this->resolveDeliveryStatus->handle($locked);

            if ($deliveryStatus !== $previousDeliveryStatus) {
                $locked->forceFill(['delivery_status' => $deliveryStatus])->saveQuietly();
                $before['delivery_status'] = $previousDeliveryStatus->value;
                $after['delivery_status'] = $deliveryStatus->value;
            }

            // Lower quantities can make an order that was only waiting on them settled.
            $this->resolveClosure->handle($locked);

            $this->syncToMasterData->handle($locked, $actor);

            activity(AuditLog::NAME)
                ->performedOn($locked)
                ->causedBy($actor)
                ->event('revised')
                ->withChanges(['old' => $before, 'attributes' => [...$after, 'reason' => trim($reason)]])
                ->log("Purchase order {$locked->display_number} revised");

            return $locked;
        });
    }

    /**
     * @param  list<array<string, mixed>>  $items
     */
    private function ensureItemRules(PurchaseOrder $purchaseOrder, array $items): void
    {
        $submitted = collect($items)->filter(fn (array $item): bool => filled($item['id'] ?? null))->keyBy(fn (array $item): int => (int) $item['id']);
        $indexes = collect($items)->mapWithKeys(fn (array $item, int $index): array => filled($item['id'] ?? null) ? [(int) $item['id'] => $index] : []);
        $errors = [];

        foreach ($purchaseOrder->items()->get() as $current) {
            $item = $submitted->get($current->id);

            if ($item === null) {
                if ($current->delivered_quantity > 0 || $current->invoiced_quantity > 0) {
                    $errors['items'] = __('Line :code was delivered or invoiced and cannot be removed.', ['code' => $current->product_code]);
                }

                continue;
            }

            $index = $indexes[$current->id];

            if ((int) $item['product_id'] !== $current->product_id) {
                $errors["items.{$index}.product_id"] = __('The product of an existing line cannot be changed; remove it and add a new line.');
            }

            if ((int) $item['quantity'] < $current->delivered_quantity) {
                $errors["items.{$index}.quantity"] = __('The quantity may not be below the delivered quantity (:quantity).', ['quantity' => $current->delivered_quantity]);
            }

            if ($current->invoiced_quantity > 0 && (int) $item['unit_price'] !== $current->unit_price) {
                $errors["items.{$index}.unit_price"] = __('The price is locked because the line has been invoiced.');
            }
        }

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }
    }

    /**
     * The discount left to give must fit the value left to invoice, otherwise the closing invoice
     * cannot reach the order discount:
     *
     *     invoiced_discount <= D <= invoiced_discount + (S - invoiced_subtotal)
     *
     * @throws ValidationException
     */
    private function ensureDiscountRange(PurchaseOrder $purchaseOrder): void
    {
        $discount = $purchaseOrder->discount_amount;
        $lowest = $purchaseOrder->invoiced_discount;
        $highest = $lowest + max(0, $purchaseOrder->subtotal - $purchaseOrder->invoiced_subtotal);

        if ($discount < $lowest || $discount > $highest) {
            throw ValidationException::withMessages([
                'discount_value' => __('This revision makes the remaining discount inconsistent with the value left to invoice.'),
            ]);
        }
    }

    private function ensureLockedHeader(PurchaseOrder $purchaseOrder): void
    {
        if ($purchaseOrder->isDirty(['discount_type', 'discount_value', 'apply_vat', 'apply_income_tax23']) && $purchaseOrder->hasInvoicedItems()) {
            throw ValidationException::withMessages([
                'discount_value' => __('Discount and taxes are locked because the order has been invoiced.'),
            ]);
        }
    }

    /**
     * What counts as a change: header fields and, per line, quantity, price, notes and BOM.
     *
     * @return array<string, mixed>
     */
    private function content(PurchaseOrder $purchaseOrder): array
    {
        $header = [];

        foreach (self::HEADER as $key) {
            $value = $purchaseOrder->getAttribute($key);
            $header[$key] = $value instanceof \BackedEnum ? $value->value : $value;
        }

        return [
            ...$header,
            'items' => $purchaseOrder->items()->with('materials')->get()->sortBy('id')->values()->map(fn (PurchaseOrderItem $item): array => [
                'id' => $item->id,
                'product_id' => $item->product_id,
                'quantity' => $item->quantity,
                'unit_price' => $item->unit_price,
                'notes' => $item->notes,
                'materials' => $item->materials->sortBy('material_id')->values()->map(fn (PurchaseOrderItemMaterial $material): array => [
                    'material_id' => $material->material_id,
                    'quantity_per_unit' => $material->quantity_per_unit,
                    'unit_price' => $material->unit_price,
                    'notes' => $material->notes,
                ])->all(),
            ])->all(),
        ];
    }

    /**
     * Complete copy of the version being replaced.
     *
     * @return array<string, mixed>
     */
    private function snapshot(PurchaseOrder $purchaseOrder): array
    {
        return [
            'header' => [...$purchaseOrder->attributesToArray(), 'display_number' => $purchaseOrder->display_number],
            'items' => $purchaseOrder->items()->with('materials')->get()->toArray(),
        ];
    }
}
