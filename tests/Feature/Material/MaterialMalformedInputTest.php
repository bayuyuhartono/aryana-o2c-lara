<?php

use App\Domains\Access\Enums\DefaultRole;
use App\Domains\Material\Models\Material;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed(RoleSeeder::class);
    $this->actingAs(User::factory()->create()->assignRole(DefaultRole::Ppic->value));
    $this->material = Material::factory()->create(['latest_price' => 1000]);
});

test('array values in material fields are rejected, not crashed on', function (string $routeName, string $field, mixed $value) {
    [$method, $url, $form] = match ($routeName) {
        'store' => ['post', route('materials.store'), route('materials.create')],
        'update' => ['put', route('materials.update', $this->material), route('materials.edit', $this->material)],
        'price' => ['put', route('materials.price.update', $this->material), route('materials.show', $this->material)],
    };
    $payload = [
        'code' => 'MAT-900', 'name' => 'Plate', 'unit' => 'pcs', 'stock' => '1', 'latest_price' => '10', 'new_price' => '10',
        $field => $value,
    ];
    $before = $this->material->fresh()->getAttributes();

    $this->{$method.'Json'}($url, $payload)->assertUnprocessable()->assertJsonValidationErrors($field);

    $this->from($form)->followingRedirects()->{$method}($url, $payload)->assertOk();

    expect(Material::query()->count())->toBe(1)
        ->and($this->material->fresh()->getAttributes())->toBe($before);
})->with([
    ['store', 'code'],
    ['store', 'name'],
    ['store', 'unit'],
    ['store', 'stock'],
    ['store', 'latest_price'],
    ['update', 'code'],
    ['update', 'name'],
    ['update', 'unit'],
    ['update', 'stock'],
    ['price', 'new_price'],
])->with([
    'list' => [['1']],
    'nested' => [['a' => ['b']]],
]);

test('array query parameters on the material list are ignored', function () {
    $this->get(route('materials.index', ['search' => ['x'], 'status' => ['y']]))
        ->assertOk()
        ->assertSee($this->material->code);
});
