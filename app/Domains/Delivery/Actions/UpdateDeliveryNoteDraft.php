<?php

namespace App\Domains\Delivery\Actions;

use App\Domains\Delivery\Enums\DeliveryNoteStatus;
use App\Domains\Delivery\Models\DeliveryNote;
use App\Domains\Shared\Exceptions\InvalidStatusTransition;
use Illuminate\Support\Facades\DB;

class UpdateDeliveryNoteDraft
{
    public function __construct(private SaveDeliveryNoteDraft $saveDraft) {}

    /**
     * @param  array<string, mixed>  $data
     *
     * @throws InvalidStatusTransition when the note is no longer a draft.
     */
    public function handle(DeliveryNote $note, array $data): DeliveryNote
    {
        return DB::transaction(function () use ($note, $data): DeliveryNote {
            $locked = DeliveryNote::query()->lockForUpdate()->findOrFail($note->getKey());

            if ($locked->status !== DeliveryNoteStatus::Draft) {
                throw InvalidStatusTransition::notEditable($locked->status);
            }

            return $this->saveDraft->handle($locked, $locked->purchaseOrder, $data);
        });
    }
}
