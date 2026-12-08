<?php

namespace App\Domains\Shared\Support;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Master data codes (code column) are unique per table and stored in upper case.
 */
final class UniqueCode
{
    /**
     * @param  class-string<Model>  $modelClass
     *
     * @throws ValidationException with the standard "unique" error on the "code" field.
     */
    public static function ensure(string $modelClass, string $code, ?Model $ignore = null): void
    {
        Validator::make(
            ['code' => self::normalize($code)],
            ['code' => [Rule::unique((new $modelClass)->getTable(), 'code')->ignore($ignore?->getKey())]],
        )->validate();
    }

    public static function normalize(string $code): string
    {
        return mb_strtoupper(trim($code));
    }
}
