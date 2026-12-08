<?php

namespace App\Domains\Access\Http\Requests;

use App\Domains\Access\Models\Role;
use App\Models\User;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\Validator;

class UpdateUserRequest extends FormRequest
{
    /**
     * Sending role_id touches the user's access, so it needs manageAccess on the target
     * (never on yourself, unless you are a Super Admin). The right to give that role is checked in after().
     */
    public function authorize(): bool
    {
        $user = $this->targetUser();

        if (! $this->user()->can('update', $user)) {
            return false;
        }

        return ! $this->has('role_id') || $this->user()->can('manageAccess', $user);
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'email' => [
                'required', 'string', 'lowercase', 'email', 'max:255',
                Rule::unique(User::class)->ignore($this->targetUser()),
            ],
            'password' => ['nullable', 'string', 'confirmed', Password::defaults()],
            'role_id' => ['sometimes', 'required', 'integer', Rule::exists(Role::class, 'id')],
        ];
    }

    /**
     * A new role may only be given when the actor passes RolePolicy::assign.
     * Keeping the role the user already has is always allowed.
     *
     * @return array<int, callable>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                $role = $this->selectedRole();

                if ($validator->errors()->has('role_id') || $role === null || $this->targetUser()->hasRole($role->name)) {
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

    public function targetUser(): User
    {
        return $this->route('user');
    }

    public function selectedRole(): ?Role
    {
        return $this->has('role_id') ? Role::query()->find($this->integer('role_id')) : null;
    }
}
