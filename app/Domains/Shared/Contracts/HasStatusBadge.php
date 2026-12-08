<?php

namespace App\Domains\Shared\Contracts;

/**
 * Status dokumen yang bisa ditampilkan lewat <x-ui.status-badge :status="...">.
 * Biasanya diimplementasikan oleh enum status (QuotationStatus, InvoiceStatus, ...).
 */
interface HasStatusBadge
{
    /**
     * Teks yang tampil di badge, mis. "Lunas (Closed)".
     */
    public function label(): string;

    /**
     * Class daisyUI untuk badge, mis. "badge-success".
     */
    public function badgeClass(): string;
}
