<?php

namespace App\Domains\Access\Http\Requests;

use App\Domains\Access\Models\Role;
use App\Models\User;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\Validator;

class StoreUserRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('create', User::class);
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'lowercase', 'email', 'max:255', Rule::unique(User::class)],
            'password' => ['required', 'string', 'confirmed', Password::defaults()],
            'role_id' => ['required', 'integer', Rule::exists(Role::class, 'id')],
        ];
    }

    /**
     * A role may only be given when the actor passes RolePolicy::assign.
     *
     * @return array<int, callable>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                $role = $this->selectedRole();

                if ($validator->errors()->has('role_id') || $role === null) {
                    return;
                }

                if ($this->user()->cannot('assign', $role)) {
                    $validator->errors()->add('role_id', __(
                        'You cannot assign the ":role" role because it has permissions you do not have.',
                        ['role' => $role->label()],
                    ));
                }
            },
        ];
    }

    public function selectedRole(): ?Role
    {
        return Role::query()->find($this->integer('role_id'));
    }
}
