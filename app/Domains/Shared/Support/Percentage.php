<?php

namespace App\Domains\Shared\Support;

use Brick\Math\BigDecimal;
use Brick\Math\BigNumber;
use InvalidArgumentException;

/**
 * Persentase 0–100, mis. tarif PPN 11 atau diskon 12,5.
 */
final readonly class Percentage
{
    private function __construct(public BigDecimal $value) {}

    public static function of(BigNumber|int|string $value): self
    {
        $percentage = BigDecimal::of($value);

        if ($percentage->isNegative() || $percentage->isGreaterThan(100)) {
            throw new InvalidArgumentException("Persentase harus di antara 0 dan 100, diberikan {$percentage}.");
        }

        return new self($percentage);
    }

    /**
     * Hitung persentase dari nominal, dibulatkan ke rupiah utuh.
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
