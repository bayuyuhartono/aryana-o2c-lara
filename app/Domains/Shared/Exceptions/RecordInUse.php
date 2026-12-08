<?php

namespace App\Domains\Shared\Exceptions;

use DomainException;
use Illuminate\Database\QueryException;
use Throwable;

/**
 * Master data cannot be deleted because other documents/records still reference it (FK restrict).
 * The message is translated with __() when thrown, so it can be shown directly as a flash error.
 */
class RecordInUse extends DomainException
{
    public const string MESSAGE = 'This data is still used by other documents. Deactivate it instead.';

    public static function make(?Throwable $previous = null): self
    {
        return new self(__(self::MESSAGE), 0, $previous);
    }

    /**
     * Integrity constraint violation (SQLSTATE 23000), including FK restrict on SQLite and MySQL.
     */
    public static function causedBy(QueryException $exception): bool
    {
        return $exception->getCode() === '23000' || str_contains($exception->getMessage(), 'FOREIGN KEY constraint failed');
    }
}
