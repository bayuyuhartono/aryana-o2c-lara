<?php

namespace App\Domains\Access\Enums;

enum OverrideEffect: string
{
    case Grant = 'grant';
    case Revoke = 'revoke';

    public function label(): string
    {
        return match ($this) {
            self::Grant => __('Allow'),
            self::Revoke => __('Deny'),
        };
    }
}
