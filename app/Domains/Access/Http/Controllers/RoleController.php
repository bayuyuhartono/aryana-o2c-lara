<?php

namespace App\Domains\Access\Http\Controllers;

use App\Domains\Access\Models\Role;
use App\Http\Controllers\Controller;
use Illuminate\View\View;

class RoleController extends Controller
{
    public function index(): View
    {
        return view('access.roles.index', [
            'roles' => Role::query()->withCount(['users', 'permissions'])->orderBy('id')->get(),
        ]);
    }
}
