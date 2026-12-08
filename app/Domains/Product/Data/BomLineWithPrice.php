<?php

namespace App\Domains\Product\Data;

use App\Domains\Material\Enums\MaterialUnit;

/**
 * BOM line with the latest material price. Property names follow the phase 2 contract (snake_case).
 */
final readonly class BomLineWithPrice
{
    public function __construct(
        public int $material_id,
        public string $code,
        public string $name,
        public MaterialUnit $unit,
        public string $quantity,
        public int $latest_price,
    ) {}
}
