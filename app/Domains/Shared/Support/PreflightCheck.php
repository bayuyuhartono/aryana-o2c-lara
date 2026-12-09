<?php

namespace App\Domains\Shared\Support;

/**
 * One line of the deploy preflight report.
 */
final readonly class PreflightCheck
{
    public function __construct(
        public string $name,
        public bool $passed,
        public string $detail = '',
    ) {}
}
