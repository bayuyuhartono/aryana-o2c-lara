<?php

namespace App\Domains\Shared\Exceptions;

use App\Domains\Shared\Enums\TaxType;
use Carbon\CarbonInterface;
use Exception;

class TaxRateNotFound extends Exception
{
    public static function for(TaxType $taxType, CarbonInterface $date): self
    {
        return new self(sprintf(
            'Tarif %s yang berlaku pada %s belum diatur.',
            $taxType->label(),
            $date->toDateString(),
        ));
    }
}
