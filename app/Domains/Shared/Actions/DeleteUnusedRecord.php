<?php

namespace App\Domains\Shared\Actions;

use App\Domains\Shared\Exceptions\RecordInUse;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

/**
 * Hard delete a master record. When it is still referenced (FK restrict), throw RecordInUse.
 */
class DeleteUnusedRecord
{
    /**
     * @throws RecordInUse
     */
    public function handle(Model $record): void
    {
        try {
            DB::transaction(fn () => $record->delete());
        } catch (QueryException $exception) {
            if (RecordInUse::causedBy($exception)) {
                throw RecordInUse::make($exception);
            }

            throw $exception;
        }
    }
}
