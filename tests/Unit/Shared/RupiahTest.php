<?php

use App\Domains\Shared\Support\Rupiah;

test('Rupiah formatting uses periods as the thousands separator', function (string|int $amount, string $expected) {
    expect(Rupiah::format($amount))->toBe($expected);
})->with([
    'zero' => [0, 'Rp 0'],
    'hundreds' => [500, 'Rp 500'],
    'millions' => [1234567, 'Rp 1.234.567'],
    'negative' => ['-1500', '-Rp 1.500'],
    'fraction is rounded' => ['999.5', 'Rp 1.000'],
]);
