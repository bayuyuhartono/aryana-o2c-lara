<?php

namespace App\Domains\Access\Actions;

use App\Domains\Access\Models\Role;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class CreateUser
{
    public function __construct(private AssignUserRole $assignUserRole) {}

    /**
     * @param  array{name: string, email: string, password: string}  $attributes
     */
    public function handle(array $attributes, Role $role): User
    {
        return DB::transaction(function () use ($attributes, $role): User {
            $user = User::query()->create([
                'name' => $attributes['name'],
                'email' => $attributes['email'],
                'password' => $attributes['password'],
            ]);

            $this->assignUserRole->handle($user, $role);

            return $user;
        });
    }
}
