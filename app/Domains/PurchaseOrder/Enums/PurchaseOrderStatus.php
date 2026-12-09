<?php

namespace App\Domains\PurchaseOrder\Enums;

use App\Domains\Shared\Contracts\HasStatusBadge;

enum PurchaseOrderStatus: string implements HasStatusBadge
{
    case Draft = 'draft';
    case Issued = 'issued';
    case Closed = 'closed';
    case Voided = 'voided';

    public function canTransitionTo(self $next): bool
    {
        return in_array($next, match ($this) {
            self::Draft => [self::Issued],
            self::Issued => [self::Closed, self::Voided],
            // Reopened automatically when a payment is voided or a delivery or invoice changes.
            self::Closed => [self::Issued],
            self::Voided => [],
        }, true);
    }

    public function label(): string
    {
        return match ($this) {
            self::Draft => __('Draft'),
            self::Issued => __('Issued'),
            self::Closed => __('Closed'),
            self::Voided => __('Voided'),
        };
    }

    public function badgeClass(): string
    {
        return match ($this) {
            self::Draft => 'badge-neutral',
            self::Issued => 'badge-info',
            self::Closed => 'badge-success',
            self::Voided => 'badge-error',
        };
    }
}
