<?php

namespace App\Domains\Payment\Enums;

use App\Domains\Shared\Contracts\HasStatusBadge;

enum PaymentStatus: string implements HasStatusBadge
{
    case Pending = 'pending';
    case Verified = 'verified';
    case Rejected = 'rejected';
    case Voided = 'voided';

    public function canTransitionTo(self $next): bool
    {
        return in_array($next, match ($this) {
            self::Pending => [self::Verified, self::Rejected],
            self::Verified => [self::Voided],
            self::Rejected, self::Voided => [],
        }, true);
    }

    public function label(): string
    {
        return match ($this) {
            self::Pending => __('Awaiting verification'),
            self::Verified => __('Verified'),
            self::Rejected => __('Rejected'),
            self::Voided => __('Voided'),
        };
    }

    public function badgeClass(): string
    {
        return match ($this) {
            self::Pending => 'badge-warning',
            self::Verified => 'badge-success',
            self::Rejected, self::Voided => 'badge-error',
        };
    }
}
