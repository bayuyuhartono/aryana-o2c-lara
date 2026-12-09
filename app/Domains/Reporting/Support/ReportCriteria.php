<?php

namespace App\Domains\Reporting\Support;

use Carbon\CarbonImmutable;

/**
 * Validated filter values for one report run. Reports read only the fields their filters() declare.
 */
final readonly class ReportCriteria
{
    public function __construct(
        public DateRange $range,
        public ?int $customerId = null,
        public ?int $productId = null,
        public ?int $materialId = null,
        public ?string $status = null,
        public CarbonImmutable $asOfDate = new CarbonImmutable,
        public ?string $groupBy = null,
        public ?string $paymentMethod = null,
        public ?string $taxType = null,
        public bool $compare = false,
    ) {}

    /**
     * @param  array<string, mixed>  $validated
     */
    public static function fromValidated(array $validated): self
    {
        $end = isset($validated['to']) ? CarbonImmutable::createFromFormat('Y-m-d', $validated['to'])->startOfDay() : CarbonImmutable::today();
        $start = isset($validated['from']) ? CarbonImmutable::createFromFormat('Y-m-d', $validated['from'])->startOfDay() : $end->startOfMonth();

        return new self(
            range: new DateRange($start, $end->max($start)),
            customerId: isset($validated['customer_id']) ? (int) $validated['customer_id'] : null,
            productId: isset($validated['product_id']) ? (int) $validated['product_id'] : null,
            materialId: isset($validated['material_id']) ? (int) $validated['material_id'] : null,
            status: $validated['status'] ?? null,
            asOfDate: isset($validated['as_of']) ? CarbonImmutable::createFromFormat('Y-m-d', $validated['as_of'])->startOfDay() : CarbonImmutable::today(),
            groupBy: $validated['group_by'] ?? null,
            paymentMethod: $validated['payment_method'] ?? null,
            taxType: $validated['tax_type'] ?? null,
            compare: (bool) ($validated['compare'] ?? false),
        );
    }

    /**
     * The same filters over the period one year earlier (for year-over-year totals).
     */
    public function yearAgo(): self
    {
        return new self(
            range: $this->range->yearAgo(),
            customerId: $this->customerId,
            productId: $this->productId,
            materialId: $this->materialId,
            status: $this->status,
            asOfDate: $this->asOfDate,
            groupBy: $this->groupBy,
            paymentMethod: $this->paymentMethod,
            taxType: $this->taxType,
            compare: false,
        );
    }
}
