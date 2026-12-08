<?php

namespace App\Domains\Material\Enums;

enum PriceChangeSource: string
{
    case Initial = 'initial';
    case Manual = 'manual';
    case PurchaseOrder = 'purchase_order';

    public function label(): string
    {
        return match ($this) {
            self::Initial => __('Initial price'),
            self::Manual => __('Manual change'),
            self::PurchaseOrder => __('Synced from PO'),
        };
    }
}
