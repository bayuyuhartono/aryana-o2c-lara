<?php

use App\Domains\Shared\Support\Rupiah;

test('format Rupiah memakai titik sebagai pemisah ribuan', function (string|int $amount, string $expected) {
    expect(Rupiah::format($amount))->toBe($expected);
})->with([
    'nol' => [0, 'Rp 0'],
    'ratusan' => [500, 'Rp 500'],
    'jutaan' => [1234567, 'Rp 1.234.567'],
    'negatif' => ['-1500', '-Rp 1.500'],
    'pecahan dibulatkan' => ['999.5', 'Rp 1.000'],
]);
