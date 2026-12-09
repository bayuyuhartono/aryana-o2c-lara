<?php

namespace App\Domains\Quotation\Console;

use App\Domains\Quotation\Actions\ExpireQuotations;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('quotations:expire')]
#[Description('Mark sent quotations past their validity date as expired')]
class ExpireQuotationsCommand extends Command
{
    public function handle(ExpireQuotations $expireQuotations): void
    {
        $this->info("Expired quotations: {$expireQuotations->handle()}");
    }
}
