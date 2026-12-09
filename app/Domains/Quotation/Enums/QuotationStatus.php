<?php

namespace App\Domains\Quotation\Enums;

use App\Domains\Shared\Contracts\HasStatusBadge;

enum QuotationStatus: string implements HasStatusBadge
{
    case Draft = 'draft';
    case Sent = 'sent';
    case Approved = 'approved';
    case Rejected = 'rejected';
    case Expired = 'expired';
    case Voided = 'voided';
    case Converted = 'converted';

    public function canTransitionTo(self $next): bool
    {
        return in_array($next, match ($this) {
            self::Draft => [self::Sent],
            self::Sent => [self::Approved, self::Rejected, self::Expired, self::Voided],
            self::Approved => [self::Voided, self::Converted],
            // Back to Approved when its purchase order draft is deleted or the order is voided.
            self::Converted => [self::Approved],
            self::Rejected, self::Expired, self::Voided => [],
        }, true);
    }

    public function label(): string
    {
        return match ($this) {
            self::Draft => __('Draft'),
            self::Sent => __('Sent'),
            self::Approved => __('Approved'),
            self::Rejected => __('Rejected'),
            self::Expired => __('Expired'),
            self::Voided => __('Voided'),
            self::Converted => __('Converted'),
        };
    }

    public function badgeClass(): string
    {
        return match ($this) {
            self::Draft => 'badge-neutral',
            self::Sent => 'badge-info',
            self::Approved => 'badge-success',
            self::Rejected => 'badge-error',
            self::Expired => 'badge-warning',
            self::Voided => 'badge-error',
            self::Converted => 'badge-primary',
        };
    }
}
