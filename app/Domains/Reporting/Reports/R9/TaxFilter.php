<?php

namespace App\Domains\Reporting\Reports\R9;

/**
 * Which invoices the tax summary lists.
 */
enum TaxFilter: string
{
    case All = 'all';
    case WithVat = 'vat';
    case WithIncomeTax23 = 'income_tax23';
}
