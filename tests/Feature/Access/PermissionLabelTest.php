<?php

use App\Domains\Access\Enums\DefaultRole;
use App\Domains\Access\Models\Role;
use App\Domains\Access\Support\PermissionRegistry;

beforeEach(function () {
    app()->setLocale('id');
});

test('the only special permission is material.sync_master', function () {
    expect(array_keys(PermissionRegistry::special()))->toBe(['material.sync_master']);
});

test('permission labels are translated', function (string $permission, string $expectedLabel) {
    expect(PermissionRegistry::label($permission))->toBe($expectedLabel);
})->with([
    'matrix' => ['customer.create', 'Klien: Tambah'],
    'update' => ['customer.update', 'Klien: Ubah'],
    'approve' => ['invoice.approve', 'Invoice: Setujui / Void'],
    'special' => ['material.sync_master', 'Material: Sinkronisasi ke Master Data'],
    'unknown' => ['foo.bar', 'foo.bar'],
]);

test('default role names are translated', function (DefaultRole $role, string $expectedLabel) {
    $model = new Role(['name' => $role->value]);
    $model->display_name = $role->displayName();

    expect($model->label())->toBe($expectedLabel);
})->with([
    'sales' => [DefaultRole::Sales, 'Sales / Admin Penjualan'],
    'ppic' => [DefaultRole::Ppic, 'Produksi / PPIC & Gudang'],
    'management' => [DefaultRole::Management, 'Manajemen / Direktur'],
]);
