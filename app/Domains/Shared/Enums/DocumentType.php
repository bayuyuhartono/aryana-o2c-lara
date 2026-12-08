<?php

namespace App\Domains\Shared\Enums;

/**
 * Jenis dokumen bernomor; value-nya adalah kode di depan nomor (KODE-ACM/YYYY/MM/XXX).
 */
enum DocumentType: string
{
    case Quotation = 'QT';
    case PurchaseOrder = 'PO';
    case DeliveryNote = 'SJ';
    case Invoice = 'INV';
    case Receipt = 'KW';

    public function label(): string
    {
        return match ($this) {
            self::Quotation => 'Quotation',
            self::PurchaseOrder => 'Purchase Order',
            self::DeliveryNote => 'Surat Jalan',
            self::Invoice => 'Invoice',
            self::Receipt => 'Kwitansi',
        };
    }
}
