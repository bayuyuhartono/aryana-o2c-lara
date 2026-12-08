<?php

namespace App\Domains\Shared\Enums;

/**
 * Numbered document types; the value is the number prefix (CODE-ACM/YYYY/MM/XXX).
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
            self::Quotation => __('Quotation'),
            self::PurchaseOrder => __('Purchase Order'),
            self::DeliveryNote => __('Delivery Note'),
            self::Invoice => __('Invoice'),
            self::Receipt => __('Receipt'),
        };
    }
}
