<?php

use App\Domains\Access\Http\Controllers\AuthenticatedSessionController;
use App\Domains\Access\Http\Controllers\RoleController;
use App\Domains\Access\Http\Controllers\RolePermissionController;
use App\Domains\Access\Http\Controllers\UserActivationController;
use App\Domains\Access\Http\Controllers\UserController;
use App\Domains\Access\Http\Controllers\UserPermissionController;
use App\Domains\Access\Models\Role;
use App\Models\User;
use Illuminate\Support\Facades\Route;

Route::middleware('guest')->group(function (): void {
    Route::get('login', [AuthenticatedSessionController::class, 'create'])->name('login');
    Route::post('login', [AuthenticatedSessionController::class, 'store'])->name('login.store');
});

Route::middleware('auth')->group(function (): void {
    Route::post('logout', [AuthenticatedSessionController::class, 'destroy'])->name('logout');

    // User management. Store and update are authorized by their form requests.
    Route::get('users', [UserController::class, 'index'])->name('users.index')->can('viewAny', User::class);
    Route::get('users/create', [UserController::class, 'create'])->name('users.create')->can('create', User::class);
    Route::post('users', [UserController::class, 'store'])->name('users.store');
    Route::get('users/{user}/edit', [UserController::class, 'edit'])->name('users.edit')->can('update', 'user');
    Route::put('users/{user}', [UserController::class, 'update'])->name('users.update');

    Route::patch('users/{user}/activate', [UserActivationController::class, 'activate'])
        ->name('users.activate')->can('manageAccess', 'user');
    Route::patch('users/{user}/deactivate', [UserActivationController::class, 'deactivate'])
        ->name('users.deactivate')->can('manageAccess', 'user');

    Route::get('users/{user}/permissions', [UserPermissionController::class, 'edit'])
        ->name('users.permissions.edit')->can('manageAccess', 'user');
    Route::put('users/{user}/permissions', [UserPermissionController::class, 'update'])
        ->name('users.permissions.update');

    // Roles and their permission matrix.
    Route::get('roles', [RoleController::class, 'index'])->name('roles.index')->can('viewAny', Role::class);
    Route::get('roles/{role}/permissions', [RolePermissionController::class, 'edit'])
        ->name('roles.permissions.edit')->can('view', 'role');
    Route::put('roles/{role}/permissions', [RolePermissionController::class, 'update'])
        ->name('roles.permissions.update');
});
