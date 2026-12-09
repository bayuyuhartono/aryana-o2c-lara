<?php

namespace App\Domains\Invoice\Policies;

use App\Domains\Invoice\Enums\InvoiceDocumentStatus;
use App\Domains\Invoice\Models\Invoice;
use App\Models\User;

/**
 * Permissions only; whether a change is legal for the status is decided by the actions.
 */
class InvoicePolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can('invoice.read');
    }

    public function view(User $user, Invoice $invoice): bool
    {
        return $user->can('invoice.read');
    }

    public function create(User $user): bool
    {
        return $user->can('invoice.create');
    }

    /**
     * Edit a draft and issue it.
     */
    public function update(User $user, Invoice $invoice): bool
    {
        return $user->can('invoice.update');
    }

    public function delete(User $user, Invoice $invoice): bool
    {
        return $user->can('invoice.delete');
    }

    /**
     * Issued, partially paid, closed and voided invoices can be printed (a voided one is marked as
     * cancelled); drafts cannot.
     */
    public function print(User $user, Invoice $invoice): bool
    {
        return $user->can('invoice.print')
            && ($invoice->status->isActive() || $invoice->status === InvoiceDocumentStatus::Voided);
    }

    public function void(User $user, Invoice $invoice): bool
    {
        return $user->can('invoice.approve');
    }
}
