<?php

namespace App\Domains\Delivery\Enums;

use App\Domains\Shared\Contracts\HasStatusBadge;

/**
 * Whether a delivery note has been billed. Owned by the Delivery domain; phase 6 refreshes it.
 */
enum InvoiceStatus: string implements HasStatusBadge
{
    case Uninvoiced = 'uninvoiced';
    case Invoiced = 'invoiced';

    public function label(): string
    {
        return match ($this) {
            self::Uninvoiced => __('Not invoiced'),
            self::Invoiced => __('Invoiced'),
        };
    }

    public function badgeClass(): string
    {
        return match ($this) {
            self::Uninvoiced => 'badge-neutral',
            self::Invoiced => 'badge-success',
        };
    }
}
