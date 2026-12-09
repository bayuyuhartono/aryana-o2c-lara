<?php

namespace App\Domains\Shared\Print;

use Illuminate\Http\Request;

/**
 * The two ways a document can be printed.
 */
enum PrintMode: string
{
    case DotMatrix = 'dot-matrix';
    case A4 = 'a4';

    /**
     * The "mode" query value; anything missing, malformed or unknown falls back to dot matrix.
     */
    public static function fromRequest(Request $request): self
    {
        $mode = $request->query('mode');

        return is_string($mode) ? (self::tryFrom($mode) ?? self::DotMatrix) : self::DotMatrix;
    }
}
