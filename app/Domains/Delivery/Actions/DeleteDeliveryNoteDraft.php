<?php

namespace App\Domains\Delivery\Actions;

use App\Domains\Delivery\Enums\DeliveryNoteStatus;
use App\Domains\Delivery\Models\DeliveryNote;
use App\Domains\Shared\Exceptions\InvalidStatusTransition;
use Illuminate\Support\Facades\DB;

class DeleteDeliveryNoteDraft
{
    /**
     * @throws InvalidStatusTransition when the note is no longer a draft.
     */
    public function handle(DeliveryNote $note): void
    {
        DB::transaction(function () use ($note): void {
            $locked = DeliveryNote::query()->lockForUpdate()->findOrFail($note->getKey());

            if ($locked->status !== DeliveryNoteStatus::Draft) {
                throw InvalidStatusTransition::notEditable($locked->status);
            }

            $locked->delete();
        });
    }
}
