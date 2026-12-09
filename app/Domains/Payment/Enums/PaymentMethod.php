<?php

namespace App\Domains\Payment\Enums;

enum PaymentMethod: string
{
    case Transfer = 'transfer';
    case Cash = 'cash';
    case Giro = 'giro';

    public function label(): string
    {
        return match ($this) {
            self::Transfer => __('Bank transfer'),
            self::Cash => __('Cash'),
            self::Giro => __('Giro'),
        };
    }
}
