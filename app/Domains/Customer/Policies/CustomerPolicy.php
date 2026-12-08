<?php

namespace App\Domains\Customer\Policies;

use App\Domains\Customer\Models\Customer;
use App\Models\User;

class CustomerPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can('customer.read');
    }

    public function view(User $user, Customer $customer): bool
    {
        return $user->can('customer.read');
    }

    public function create(User $user): bool
    {
        return $user->can('customer.create');
    }

    public function update(User $user, Customer $customer): bool
    {
        return $user->can('customer.update');
    }

    public function delete(User $user, Customer $customer): bool
    {
        return $user->can('customer.delete');
    }
}
