<?php

namespace App\Domains\Access\Actions;

use App\Domains\Access\Models\Role;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class UpdateUser
{
    public function __construct(private AssignUserRole $assignUserRole) {}

    /**
     * The password only changes when it is filled in. The role only changes when $role is given.
     *
     * @param  array{name: string, email: string, password?: string|null}  $attributes
     */
    public function handle(User $user, array $attributes, ?Role $role = null): User
    {
        return DB::transaction(function () use ($user, $attributes, $role): User {
            $user->fill([
                'name' => $attributes['name'],
                'email' => $attributes['email'],
            ]);

            if (filled($attributes['password'] ?? null)) {
                $user->password = $attributes['password'];
            }

            $user->save();

            if ($role !== null && ! $user->hasRole($role)) {
                $this->assignUserRole->handle($user, $role);
            }

            return $user;
        });
    }
}
