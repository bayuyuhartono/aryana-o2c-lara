<?php

namespace App\Domains\Access\Http\Requests;

use App\Domains\Access\Enums\DefaultRole;
use App\Domains\Access\Models\Role;
use App\Domains\Access\Support\PermissionRegistry;
use App\Domains\Access\Support\PermissionResolver;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class UpdateRolePermissionsRequest extends FormRequest
{
    /**
     * The super-admin matrix is read-only for everyone, including a Super Admin who
     * passes Gate::before. RolePolicy also rejects the role the actor holds.
     */
    public function authorize(): bool
    {
        $role = $this->targetRole();

        return $role->name !== DefaultRole::SuperAdmin->value
            && $this->user()->can('update', $role);
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'permissions' => ['array'],
            'permissions.*' => ['string', 'distinct', Rule::in(PermissionRegistry::all())],
        ];
    }

    /**
     * A permission may only be added when the actor effectively holds it. Removing is always allowed.
     *
     * @return array<int, callable>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if ($validator->errors()->isNotEmpty()) {
                    return;
                }

                $currentPermissions = $this->targetRole()->permissions()->pluck('name')->all();
                $actorPermissions = app(PermissionResolver::class)->effectivePermissions($this->user());

                foreach ((array) $this->input('permissions', []) as $index => $permission) {
                    if (in_array($permission, $currentPermissions, true) || in_array($permission, $actorPermissions, true)) {
                        continue;
                    }

                    $validator->errors()->add("permissions.{$index}", __(
                        'You do not have the ":label" permission (:permission), so you cannot add it to a role.',
                        ['label' => PermissionRegistry::label($permission), 'permission' => $permission],
                    ));
                }
            },
        ];
    }

    /**
     * @return list<string>
     */
    public function permissionNames(): array
    {
        return array_values($this->validated('permissions', []));
    }

    private function targetRole(): Role
    {
        return $this->route('role');
    }
}
