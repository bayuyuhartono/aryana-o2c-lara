<?php

namespace App\Domains\Delivery\Enums;

use App\Domains\Shared\Contracts\HasStatusBadge;

enum DeliveryNoteStatus: string implements HasStatusBadge
{
    case Draft = 'draft';
    case Issued = 'issued';
    case Voided = 'voided';

    public function canTransitionTo(self $next): bool
    {
        return in_array($next, match ($this) {
            self::Draft => [self::Issued],
            self::Issued => [self::Voided],
            self::Voided => [],
        }, true);
    }

    public function label(): string
    {
        return match ($this) {
            self::Draft => __('Draft'),
            self::Issued => __('Issued'),
            self::Voided => __('Voided'),
        };
    }

    public function badgeClass(): string
    {
        return match ($this) {
            self::Draft => 'badge-neutral',
            self::Issued => 'badge-info',
            self::Voided => 'badge-error',
        };
    }
}
