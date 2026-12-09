<?php

use App\Domains\Customer\Actions\CreateCustomer;
use App\Domains\Customer\Actions\DeleteCustomer;
use App\Domains\Customer\Actions\UpdateCustomer;
use App\Domains\Customer\Models\Customer;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Spatie\Activitylog\Models\Activity;

uses(RefreshDatabase::class);

/**
 * @return array<string, string|null>
 */
function customerAttributes(array $overrides = []): array
{
    return [
        'code' => 'cust-001',
        'company_name' => 'PT Sinar Logistik',
        'npwp' => '01.234.567.8-901.000',
        'pic_name' => 'Budi',
        'pic_phone' => null,
        'pic_email' => null,
        'shipping_address' => 'Jl. Raya Bekasi 21',
        'billing_address' => 'Jl. Raya Bekasi 21',
        ...$overrides,
    ];
}

test('create stores the code in upper case and the npwp as digits only', function () {
    $customer = app(CreateCustomer::class)->handle(customerAttributes());

    expect($customer->fresh())
        ->code->toBe('CUST-001')
        ->npwp->toBe('012345678901000')
        ->formatted_npwp->toBe('01.234.567.8-901.000')
        ->is_active->toBeTrue();
});

test('a 16 digit npwp is accepted and shown as is', function () {
    $customer = app(CreateCustomer::class)->handle(customerAttributes(['npwp' => '3174 0123 4567 0001']));

    expect($customer->formatted_npwp)->toBe('3174012345670001');
});

test('npwp must have 15 or 16 digits', function (string $npwp) {
    app(CreateCustomer::class)->handle(customerAttributes(['npwp' => $npwp]));
})->with(['too short' => '12345678901234', 'too long' => '12345678901234567'])->throws(ValidationException::class);

test('the code must be unique regardless of case', function () {
    Customer::factory()->create(['code' => 'CUST-001']);

    expect(fn () => app(CreateCustomer::class)->handle(customerAttributes(['code' => 'cust-001'])))
        ->toThrow(fn (ValidationException $exception) => expect($exception->errors())->toHaveKey('code'));
});

test('update keeps its own code and rejects a code used by another customer', function () {
    $customer = Customer::factory()->create(['code' => 'CUST-001']);
    Customer::factory()->create(['code' => 'CUST-002']);
    $updateCustomer = app(UpdateCustomer::class);

    $updateCustomer->handle($customer, ['code' => 'CUST-001', 'company_name' => 'PT Baru']);

    expect($customer->fresh()->company_name)->toBe('PT Baru')
        ->and(fn () => $updateCustomer->handle($customer, ['code' => 'cust-002']))->toThrow(ValidationException::class);
});

test('customer changes are written to the audit log', function () {
    $customer = app(CreateCustomer::class)->handle(customerAttributes());

    app(UpdateCustomer::class)->handle($customer, ['pic_name' => 'Sari']);

    $activity = Activity::query()->inLog('audit')->forEvent('updated')->sole();
    expect($activity->subject->is($customer))->toBeTrue()
        ->and($activity->attribute_changes->all())->toEqual(['attributes' => ['pic_name' => 'Sari'], 'old' => ['pic_name' => 'Budi']]);
});

test('an unused customer can be deleted', function () {
    $customer = Customer::factory()->create();

    app(DeleteCustomer::class)->handle($customer);

    expect(Customer::query()->count())->toBe(0);
});
