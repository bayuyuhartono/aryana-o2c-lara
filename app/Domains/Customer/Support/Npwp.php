<?php

namespace App\Domains\Customer\Support;

use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

/**
 * NPWP is stored as digits only: 15 digits (legacy format) or 16 digits (NIK format).
 */
final class Npwp
{
    public static function digits(?string $npwp): ?string
    {
        $digits = preg_replace('/\D/', '', (string) $npwp);

        return $digits === '' ? null : $digits;
    }

    /**
     * 15 digits → 01.234.567.8-901.234. 16 digits are shown as-is.
     */
    public static function format(?string $npwp): ?string
    {
        $digits = self::digits($npwp);

        if ($digits === null || strlen($digits) !== 15) {
            return $digits;
        }

        return sprintf(
            '%s.%s.%s.%s-%s.%s',
            substr($digits, 0, 2),
            substr($digits, 2, 3),
            substr($digits, 5, 3),
            substr($digits, 8, 1),
            substr($digits, 9, 3),
            substr($digits, 12, 3),
        );
    }

    /**
     * Optional; when filled it must have 15 or 16 digits (punctuation is ignored).
     *
     * @throws ValidationException with the standard "digits_between" error on the "npwp" field.
     */
    public static function ensureValid(?string $npwp): void
    {
        Validator::make(
            ['npwp' => self::digits($npwp)],
            ['npwp' => ['nullable', 'digits_between:15,16']],
        )->validate();
    }
}
