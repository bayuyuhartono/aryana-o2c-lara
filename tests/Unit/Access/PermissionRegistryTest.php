<?php

use App\Domains\Access\Enums\PermissionAction;
use App\Domains\Access\Enums\PermissionModule;
use App\Domains\Access\Support\PermissionRegistry;

test('permission names use the module.action format', function () {
    expect(PermissionRegistry::name(PermissionModule::PurchaseOrder, PermissionAction::Approve))->toBe('purchase_order.approve');
});

test('all contains the full 13-module by 6-action matrix plus material.sync_master without duplicates', function () {
    $permissionNames = PermissionRegistry::all();

    expect($permissionNames)->toHaveCount(13 * 6 + 1)
        ->and(array_unique($permissionNames))->toHaveCount(count($permissionNames))
        ->and($permissionNames)->toContain('customer.create', 'setting.print', 'material.sync_master');
});

test('matrix is shaped as module => action => permission name', function () {
    $matrix = PermissionRegistry::matrix();

    expect(array_keys($matrix))->toBe(array_column(PermissionModule::cases(), 'value'))
        ->and($matrix['delivery'])->toBe([
            'create' => 'delivery.create',
            'read' => 'delivery.read',
            'update' => 'delivery.update',
            'delete' => 'delivery.delete',
            'approve' => 'delivery.approve',
            'print' => 'delivery.print',
        ]);
});

test('exists only recognises official permissions', function () {
    expect(PermissionRegistry::exists('quotation.print'))->toBeTrue()
        ->and(PermissionRegistry::exists('quotation.export'))->toBeFalse()
        ->and(PermissionRegistry::exists('viewAny'))->toBeFalse();
});
