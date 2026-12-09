<?php

namespace App\Domains\Quotation\Policies;

use App\Domains\Quotation\Models\Quotation;
use App\Models\User;

/**
 * Permissions only; whether a status change is legal is decided by the actions.
 */
class QuotationPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can('quotation.read');
    }

    public function view(User $user, Quotation $quotation): bool
    {
        return $user->can('quotation.read');
    }

    public function create(User $user): bool
    {
        return $user->can('quotation.create');
    }

    public function update(User $user, Quotation $quotation): bool
    {
        return $user->can('quotation.update');
    }

    public function delete(User $user, Quotation $quotation): bool
    {
        return $user->can('quotation.delete');
    }

    public function send(User $user, Quotation $quotation): bool
    {
        return $user->can('quotation.update');
    }

    /**
     * Approve, reject and void.
     */
    public function approve(User $user, Quotation $quotation): bool
    {
        return $user->can('quotation.approve');
    }
}
