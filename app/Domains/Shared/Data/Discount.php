<?php

namespace App\Domains\Shared\Data;

use App\Domains\Shared\Enums\DiscountType;
use App\Domains\Shared\Support\Percentage;
use App\Domains\Shared\Support\Rupiah;
use Brick\Math\BigDecimal;
use Brick\Math\BigNumber;
use InvalidArgumentException;

/**
 * Document discount: a fixed rupiah amount or a percentage of the subtotal.
 */
final readonly class Discount
{
    private function __construct(
        public DiscountType $type,
        public BigDecimal $value,
    ) {}

    public static function nominal(BigNumber|int|string $amount): self
    {
        $rupiah = Rupiah::of($amount);

        if ($rupiah->isNegative()) {
            throw new InvalidArgumentException('A fixed discount may not be negative.');
        }

        return new self(DiscountType::Nominal, $rupiah);
    }

    public static function percentage(BigNumber|int|string $percent): self
    {
        return new self(DiscountType::Percentage, Percentage::of($percent)->value);
    }

    public static function from(DiscountType $type, BigNumber|int|string $value): self
    {
        return match ($type) {
            DiscountType::Nominal => self::nominal($value),
            DiscountType::Percentage => self::percentage($value),
        };
    }

    /**
     * Discount amount for the given subtotal, in whole rupiah.
     *
     * @throws InvalidArgumentException when a fixed discount exceeds the subtotal.
     */
    public function amountFor(BigDecimal $subtotal): BigDecimal
    {
        if ($this->type === DiscountType::Percentage) {
            return Percentage::of($this->value)->applyTo($subtotal);
        }

        if ($this->value->isGreaterThan($subtotal)) {
            throw new InvalidArgumentException(sprintf(
                'The discount %s exceeds the subtotal %s.',
                Rupiah::format($this->value),
                Rupiah::format($subtotal),
            ));
        }

        return $this->value;
    }
}
