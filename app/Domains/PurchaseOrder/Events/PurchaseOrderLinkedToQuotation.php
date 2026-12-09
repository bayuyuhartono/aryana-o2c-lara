<?php

namespace App\Domains\PurchaseOrder\Events;

use App\Models\User;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;

class PurchaseOrderLinkedToQuotation implements ShouldDispatchAfterCommit
{
    use Dispatchable;

    public function __construct(public int $quotationId, public ?User $actor = null) {}
}
