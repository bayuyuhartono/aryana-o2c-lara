<?php

namespace App\Domains\Quotation\Events;

use App\Domains\Quotation\Models\Quotation;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;

class QuotationApproved implements ShouldDispatchAfterCommit
{
    use Dispatchable;

    public function __construct(public Quotation $quotation) {}
}
