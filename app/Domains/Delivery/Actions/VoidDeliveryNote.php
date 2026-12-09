<?php

namespace App\Domains\Delivery\Actions;

use App\Domains\Delivery\Enums\DeliveryNoteStatus;
use App\Domains\Delivery\Enums\InvoiceStatus;
use App\Domains\Delivery\Models\DeliveryNote;
use App\Domains\Shared\Exceptions\InvalidStatusTransition;
use App\Models\User;
use Illuminate\Validation\ValidationException;

class VoidDeliveryNote
{
    public function __construct(private TransitionDeliveryNote $transition) {}

    /**
     * The delivered quantities of the order go back down through the same event.
     *
     * @throws InvalidStatusTransition
     * @throws ValidationException without a reason, or when the note has been invoiced.
     */
    public function handle(DeliveryNote $note, User $actor, string $reason): DeliveryNote
    {
        if (blank($reason)) {
            throw ValidationException::withMessages(['void_reason' => __('A reason is required to void a document.')]);
        }

        return $this->transition->handle($note, DeliveryNoteStatus::Voided, function (DeliveryNote $locked) use ($actor, $reason): void {
            if ($locked->invoice_status === InvoiceStatus::Invoiced) {
                throw ValidationException::withMessages(['void_reason' => __('An invoiced delivery note cannot be voided. Void the invoice first.')]);
            }

            $locked->forceFill(['voided_at' => now(), 'voided_by' => $actor->id, 'void_reason' => trim($reason)]);
        }, $actor);
    }
}
