<?php

namespace App\Domains\Shared\Support;

use Brick\Math\BigDecimal;
use Brick\Math\BigNumber;
use InvalidArgumentException;

/**
 * A percentage between 0 and 100, e.g. VAT rate 11 or discount 12.5.
 */
final readonly class Percentage
{
    private function __construct(public BigDecimal $value) {}

    public static function of(BigNumber|int|string $value): self
    {
        $percentage = BigDecimal::of($value);

        if ($percentage->isNegative() || $percentage->isGreaterThan(100)) {
            throw new InvalidArgumentException("A percentage must be between 0 and 100, {$percentage} given.");
        }

        return new self($percentage);
    }

    /**
     * Apply the percentage to an amount, rounded to whole rupiah.
     */
    public function applyTo(BigNumber|int|string $amount): BigDecimal
    {
        return Rupiah::of(BigDecimal::of($amount)->multipliedBy($this->value)->dividedByExact(100));
    }

    public function toString(): string
    {
        return $this->value->strippedOfTrailingZeros()->toString();
    }
}
