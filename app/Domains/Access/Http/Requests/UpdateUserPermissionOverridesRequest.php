<?php

namespace App\Domains\Access\Http\Requests;

use App\Domains\Access\Enums\OverrideEffect;
use App\Domains\Access\Models\UserPermissionOverride;
use App\Domains\Access\Support\PermissionRegistry;
use App\Domains\Access\Support\PermissionResolver;
use App\Models\User;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * The form posts overrides[module][action] = inherit|grant|revoke, e.g. overrides[customer][create]
 * and overrides[material][sync_master]. Nested keys avoid clashing with the validator's dot notation.
 */
class UpdateUserPermissionOverridesRequest extends FormRequest
{
    /**
     * Form value for "follow the role" (no override).
     */
    public const string INHERIT = 'inherit';

    public function authorize(): bool
    {
        return $this->user()->can('manageAccess', $this->targetUser());
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string|Closure>
     */
    public function rules(): array
    {
        return [
            'overrides' => ['required', 'array', function (string $attribute, mixed $value, Closure $fail): void {
                $unknownPermissions = array_diff(array_keys($this->flattenedChoices()), PermissionRegistry::all());

                if ($unknownPermissions !== []) {
                    $fail(__('Unknown permission: :permissions.', ['permissions' => implode(', ', $unknownPermissions)]));
                }
            }],
            'overrides.*' => ['required', 'array'],
            'overrides.*.*' => ['required', 'string', Rule::in([self::INHERIT, ...array_column(OverrideEffect::cases(), 'value')])],
        ];
    }

    /**
     * A new "grant" override is only allowed for a permission the actor effectively holds.
     * Existing grants, revokes and "follow the role" are always allowed.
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

                $existingGrants = $this->targetUser()->permissionOverrides()->with('permission')->get()
                    ->filter(fn (UserPermissionOverride $override): bool => $override->effect === OverrideEffect::Grant)
                    ->map(fn (UserPermissionOverride $override): string => $override->permission->name)
                    ->all();
                $actorPermissions = app(PermissionResolver::class)->effectivePermissions($this->user());

                foreach ($this->flattenedChoices() as $permission => $choice) {
                    if ($choice !== OverrideEffect::Grant->value
                        || in_array($permission, $existingGrants, true)
                        || in_array($permission, $actorPermissions, true)) {
                        continue;
                    }

                    $validator->errors()->add("overrides.{$permission}", __(
                        'You do not have the ":label" permission (:permission), so you cannot grant it.',
                        ['label' => PermissionRegistry::label($permission), 'permission' => $permission],
                    ));
                }
            },
        ];
    }

    /**
     * Override per permission name; null means "follow the role".
     *
     * @return array<string, OverrideEffect|null>
     */
    public function effects(): array
    {
        return array_map(
            fn (string $choice): ?OverrideEffect => OverrideEffect::tryFrom($choice),
            $this->flattenedChoices(),
        );
    }

    private function targetUser(): User
    {
        return $this->route('user');
    }

    /**
     * Runs before type validation has stopped the request, so malformed entries are skipped here
     * and reported by the overrides.* / overrides.*.* rules.
     *
     * @return array<string, string>
     */
    private function flattenedChoices(): array
    {
        $choices = [];

        $overrides = $this->input('overrides');

        foreach (is_array($overrides) ? $overrides : [] as $module => $actions) {
            foreach (is_array($actions) ? $actions : [] as $action => $choice) {
                if (is_string($choice)) {
                    $choices["{$module}.{$action}"] = $choice;
                }
            }
        }

        return $choices;
    }
}
