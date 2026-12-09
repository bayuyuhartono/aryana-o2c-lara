<?php

namespace App\Domains\PurchaseOrder\Policies;

use App\Domains\PurchaseOrder\Models\PurchaseOrder;
use App\Models\User;

/**
 * Permissions only; whether a change is legal for the status is decided by the actions.
 */
class PurchaseOrderPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can('purchase_order.read');
    }

    public function view(User $user, PurchaseOrder $purchaseOrder): bool
    {
        return $user->can('purchase_order.read');
    }

    public function create(User $user): bool
    {
        return $user->can('purchase_order.create');
    }

    /**
     * Edit a draft, issue and revise.
     */
    public function update(User $user, PurchaseOrder $purchaseOrder): bool
    {
        return $user->can('purchase_order.update');
    }

    public function delete(User $user, PurchaseOrder $purchaseOrder): bool
    {
        return $user->can('purchase_order.delete');
    }

    public function void(User $user, PurchaseOrder $purchaseOrder): bool
    {
        return $user->can('purchase_order.approve');
    }
}
