<?php

namespace App\Domains\Shared\Exceptions;

use App\Domains\Shared\Contracts\HasStatusBadge;
use DomainException;

/**
 * A document status change that its status enum does not allow. Messages are translated when
 * thrown and safe to show as a flash error.
 */
class InvalidStatusTransition extends DomainException
{
    public static function between(HasStatusBadge $from, HasStatusBadge $to): self
    {
        return new self(__('A document with status ":from" cannot be changed to ":to".', [
            'from' => $from->label(),
            'to' => $to->label(),
        ]));
    }

    public static function notEditable(HasStatusBadge $status): self
    {
        return new self(__('Only drafts can be changed or deleted; this document is ":status".', [
            'status' => $status->label(),
        ]));
    }

    public static function notRevisable(HasStatusBadge $status): self
    {
        return new self(__('Only issued documents can be revised; this document is ":status".', [
            'status' => $status->label(),
        ]));
    }
}
