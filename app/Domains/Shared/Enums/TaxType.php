<?php

namespace App\Domains\Shared\Enums;

enum TaxType: string
{
    case Vat = 'ppn';
    case IncomeTax23 = 'pph23';

    public function label(): string
    {
        return match ($this) {
            self::Vat => __('VAT'),
            self::IncomeTax23 => __('Income Tax Art. 23'),
        };
    }
}
