<?php

use App\Domains\Shared\Support\Terbilang;

test('amounts are spelled in Indonesian', function (int $amount, string $expected) {
    expect(Terbilang::rupiah($amount))->toBe($expected);
})->with([
    'zero' => [0, 'nol rupiah'],
    'one' => [1, 'satu rupiah'],
    'ten' => [10, 'sepuluh rupiah'],
    'eleven' => [11, 'sebelas rupiah'],
    'thirteen' => [13, 'tiga belas rupiah'],
    'twenty' => [20, 'dua puluh rupiah'],
    'twenty five' => [25, 'dua puluh lima rupiah'],
    'one hundred' => [100, 'seratus rupiah'],
    'one hundred eleven' => [111, 'seratus sebelas rupiah'],
    'two hundred' => [200, 'dua ratus rupiah'],
    'a thousand' => [1_000, 'seribu rupiah'],
    'a thousand and one' => [1_001, 'seribu satu rupiah'],
    'a thousand one hundred' => [1_100, 'seribu seratus rupiah'],
    'two thousand' => [2_000, 'dua ribu rupiah'],
    'eleven thousand' => [11_000, 'sebelas ribu rupiah'],
    'a hundred thousand' => [100_000, 'seratus ribu rupiah'],
    'one million' => [1_000_000, 'satu juta rupiah'],
    'mixed' => [1_250_500, 'satu juta dua ratus lima puluh ribu lima ratus rupiah'],
    'invoice total' => [4_399_636, 'empat juta tiga ratus sembilan puluh sembilan ribu enam ratus tiga puluh enam rupiah'],
    'one billion' => [1_000_000_000, 'satu miliar rupiah'],
    'billions with a thousand' => [1_001_001_000, 'satu miliar satu juta seribu rupiah'],
    'one trillion' => [1_000_000_000_000, 'satu triliun rupiah'],
    'column maximum' => [999_999_999_999_999, 'sembilan ratus sembilan puluh sembilan triliun sembilan ratus sembilan puluh sembilan miliar sembilan ratus sembilan puluh sembilan juta sembilan ratus sembilan puluh sembilan ribu sembilan ratus sembilan puluh sembilan rupiah'],
    'negative' => [-1_500, 'minus seribu lima ratus rupiah'],
]);

test('words has no currency', function () {
    expect(Terbilang::words(25))->toBe('dua puluh lima');
});
