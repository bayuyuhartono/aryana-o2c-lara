<?php

namespace App\Domains\PurchaseOrder\Enums;

use App\Domains\Shared\Contracts\HasStatusBadge;

enum DeliveryStatus: string implements HasStatusBadge
{
    case NotDelivered = 'not_delivered';
    case PartiallyDelivered = 'partially_delivered';
    case FullyDelivered = 'fully_delivered';

    public function label(): string
    {
        return match ($this) {
            self::NotDelivered => __('Not delivered'),
            self::PartiallyDelivered => __('Partially delivered'),
            self::FullyDelivered => __('Fully delivered'),
        };
    }

    public function badgeClass(): string
    {
        return match ($this) {
            self::NotDelivered => 'badge-neutral',
            self::PartiallyDelivered => 'badge-warning',
            self::FullyDelivered => 'badge-success',
        };
    }
}
