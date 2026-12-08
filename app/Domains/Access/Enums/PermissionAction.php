<?php

namespace App\Domains\Access\Enums;

enum PermissionAction: string
{
    case Create = 'create';
    case Read = 'read';
    case Update = 'update';
    case Delete = 'delete';
    case Approve = 'approve';
    case Print = 'print';

    public function label(): string
    {
        return match ($this) {
            self::Create => __('Create'),
            self::Read => __('View'),
            self::Update => __('Update'),
            self::Delete => __('Delete'),
            self::Approve => __('Approve / Void'),
            self::Print => __('Print'),
        };
    }
}
