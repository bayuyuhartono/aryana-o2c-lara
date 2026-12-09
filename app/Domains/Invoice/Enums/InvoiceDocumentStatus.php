<?php

namespace App\Domains\Invoice\Enums;

use App\Domains\Shared\Contracts\HasStatusBadge;

/**
 * Invoice document status. (Delivery\Enums\InvoiceStatus is something else: whether a delivery note
 * has been billed.) PartiallyPaid and Closed are driven by payments in phase 7.
 */
enum InvoiceDocumentStatus: string implements HasStatusBadge
{
    case Draft = 'draft';
    case Issued = 'issued';
    case PartiallyPaid = 'partially_paid';
    case Closed = 'closed';
    case Voided = 'voided';

    /**
     * Issued, partially paid or closed: the statuses that hold on to their delivery notes.
     *
     * @return list<self>
     */
    public static function active(): array
    {
        return [self::Issued, self::PartiallyPaid, self::Closed];
    }

    public function isActive(): bool
    {
        return in_array($this, self::active(), true);
    }

    public function canTransitionTo(self $next): bool
    {
        return in_array($next, match ($this) {
            self::Draft => [self::Issued],
            self::Issued => [self::PartiallyPaid, self::Closed, self::Voided],
            self::PartiallyPaid => [self::Issued, self::Closed],
            // Closed may be voided only when there was nothing to pay (VoidInvoice checks).
            self::Closed => [self::Issued, self::PartiallyPaid, self::Voided],
            self::Voided => [],
        }, true);
    }

    public function label(): string
    {
        return match ($this) {
            self::Draft => __('Draft'),
            self::Issued => __('Issued'),
            self::PartiallyPaid => __('Partially paid'),
            self::Closed => __('Paid (Closed)'),
            self::Voided => __('Voided'),
        };
    }

    public function badgeClass(): string
    {
        return match ($this) {
            self::Draft => 'badge-neutral',
            self::Issued => 'badge-info',
            self::PartiallyPaid => 'badge-warning',
            self::Closed => 'badge-success',
            self::Voided => 'badge-error',
        };
    }
}
