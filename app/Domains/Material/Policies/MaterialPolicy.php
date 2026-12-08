<?php

namespace App\Domains\Material\Policies;

use App\Domains\Material\Models\Material;
use App\Models\User;

class MaterialPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can('material.read');
    }

    public function view(User $user, Material $material): bool
    {
        return $user->can('material.read');
    }

    public function create(User $user): bool
    {
        return $user->can('material.create');
    }

    public function update(User $user, Material $material): bool
    {
        return $user->can('material.update');
    }

    public function delete(User $user, Material $material): bool
    {
        return $user->can('material.delete');
    }
}
