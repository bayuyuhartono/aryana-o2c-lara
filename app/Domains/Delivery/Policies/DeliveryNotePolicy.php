<?php

namespace App\Domains\Delivery\Policies;

use App\Domains\Delivery\Enums\DeliveryNoteStatus;
use App\Domains\Delivery\Models\DeliveryNote;
use App\Models\User;

/**
 * Permissions only; whether a change is legal for the status is decided by the actions.
 */
class DeliveryNotePolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can('delivery.read');
    }

    public function view(User $user, DeliveryNote $deliveryNote): bool
    {
        return $user->can('delivery.read');
    }

    public function create(User $user): bool
    {
        return $user->can('delivery.create');
    }

    /**
     * Edit a draft and issue it.
     */
    public function update(User $user, DeliveryNote $deliveryNote): bool
    {
        return $user->can('delivery.update');
    }

    public function delete(User $user, DeliveryNote $deliveryNote): bool
    {
        return $user->can('delivery.delete');
    }

    /**
     * Issued and voided notes can be printed (a voided one is marked as cancelled); drafts cannot.
     */
    public function print(User $user, DeliveryNote $deliveryNote): bool
    {
        return $user->can('delivery.print')
            && in_array($deliveryNote->status, [DeliveryNoteStatus::Issued, DeliveryNoteStatus::Voided], true);
    }

    public function void(User $user, DeliveryNote $deliveryNote): bool
    {
        return $user->can('delivery.approve');
    }
}
