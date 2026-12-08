<?php

namespace App\Domains\Product\Policies;

use App\Domains\Product\Models\Product;
use App\Models\User;

class ProductPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can('product.read');
    }

    public function view(User $user, Product $product): bool
    {
        return $user->can('product.read');
    }

    public function create(User $user): bool
    {
        return $user->can('product.create');
    }

    public function update(User $user, Product $product): bool
    {
        return $user->can('product.update');
    }

    public function delete(User $user, Product $product): bool
    {
        return $user->can('product.delete');
    }
}
