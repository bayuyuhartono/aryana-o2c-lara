<?php

namespace App\Domains\Access\Http\Controllers;

use App\Domains\Access\Actions\CreateUser;
use App\Domains\Access\Actions\UpdateUser;
use App\Domains\Access\Exceptions\AccessRuleViolation;
use App\Domains\Access\Http\Requests\StoreUserRequest;
use App\Domains\Access\Http\Requests\UpdateUserRequest;
use App\Domains\Access\Models\Role;
use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class UserController extends Controller
{
    public function index(Request $request): View
    {
        $search = is_string($request->query('search')) ? trim($request->query('search')) : '';

        $users = User::query()
            ->with('roles')
            ->when($search !== '', function (Builder $query) use ($search): void {
                $query->where(function (Builder $query) use ($search): void {
                    $query->whereLike('name', "%{$search}%")
                        ->orWhereLike('email', "%{$search}%");
                });
            })
            ->orderBy('name')
            ->paginate(15)
            ->withQueryString();

        return view('access.users.index', [
            'users' => $users,
            'search' => $search,
        ]);
    }

    public function create(Request $request): View
    {
        return view('access.users.create', $this->roleOptions($request->user()));
    }

    public function store(StoreUserRequest $request, CreateUser $createUser): RedirectResponse
    {
        $user = $createUser->handle(
            $request->safe()->only(['name', 'email', 'password']),
            $request->selectedRole(),
        );

        return redirect()->route('users.index')
            ->with('success', __('User :name has been created.', ['name' => $user->name]));
    }

    public function edit(Request $request, User $user): View
    {
        return view('access.users.edit', [
            'user' => $user->load('roles'),
            'canManageAccess' => $request->user()->can('manageAccess', $user),
            ...$this->roleOptions($request->user()),
        ]);
    }

    public function update(UpdateUserRequest $request, User $user, UpdateUser $updateUser): RedirectResponse
    {
        try {
            $updateUser->handle(
                $user,
                $request->safe()->only(['name', 'email', 'password']),
                $request->selectedRole(),
            );
        } catch (AccessRuleViolation $violation) {
            return back()->withInput($request->except('password', 'password_confirmation'))
                ->with('error', __($violation->getMessage()));
        }

        return redirect()->route('users.index')
            ->with('success', __('User :name has been updated.', ['name' => $user->name]));
    }

    /**
     * Every role, plus the ids of the roles the actor may assign (the others are shown disabled).
     *
     * @return array{roles: Collection<int, Role>, assignableRoleIds: list<int>}
     */
    private function roleOptions(User $actor): array
    {
        $roles = Role::query()->with('permissions')->orderBy('id')->get();

        return [
            'roles' => $roles,
            'assignableRoleIds' => $roles
                ->filter(fn (Role $role): bool => $actor->can('assign', $role))
                ->pluck('id')
                ->all(),
        ];
    }
}
