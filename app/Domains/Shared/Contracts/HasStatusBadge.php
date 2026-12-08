<?php

namespace App\Domains\Shared\Contracts;

/**
 * A document status that can be rendered with <x-ui.status-badge :status="...">.
 * Usually implemented by status enums (QuotationStatus, InvoiceStatus, ...).
 */
interface HasStatusBadge
{
    /**
     * Translated badge text, e.g. __('Paid (Closed)').
     */
    public function label(): string;

    /**
     * daisyUI badge class, e.g. "badge-success".
     */
    public function badgeClass(): string;
}
