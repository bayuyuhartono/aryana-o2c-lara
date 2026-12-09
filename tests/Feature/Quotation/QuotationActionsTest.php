<?php

use App\Domains\Customer\Models\Customer;
use App\Domains\Product\Models\Product;
use App\Domains\Quotation\Actions\ApproveQuotation;
use App\Domains\Quotation\Actions\CreateQuotationDraft;
use App\Domains\Quotation\Actions\DeleteQuotationDraft;
use App\Domains\Quotation\Actions\DuplicateQuotation;
use App\Domains\Quotation\Actions\ExpireQuotations;
use App\Domains\Quotation\Actions\RejectQuotation;
use App\Domains\Quotation\Actions\SendQuotation;
use App\Domains\Quotation\Actions\UpdateQuotationDraft;
use App\Domains\Quotation\Actions\VoidQuotation;
use App\Domains\Quotation\Enums\QuotationStatus;
use App\Domains\Quotation\Events\QuotationApproved;
use App\Domains\Quotation\Models\Quotation;
use App\Domains\Shared\Enums\DiscountType;
use App\Domains\Shared\Exceptions\InvalidStatusTransition;
use App\Domains\Shared\Models\TaxRate;
use App\Models\User;
use Database\Seeders\TaxRateSeeder;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Event;
use Illuminate\Validation\ValidationException;
use Spatie\Activitylog\Models\Activity;

require_once __DIR__.'/../Audit/AuditAssertions.php';

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->travelTo('2026-12-09 10:00:00');
    $this->seed(TaxRateSeeder::class);
    $this->actor = User::factory()->create();
    $this->customer = Customer::factory()->create(['company_name' => 'PT Original']);
    $this->product = Product::factory()->create(['name' => 'Trolley A', 'standard_price' => 1_000_000]);
});

/**
 * @param  array<string, mixed>  $overrides
 * @return array<string, mixed>
 */
function draftData(array $overrides = []): array
{
    return [
        'customer_id' => test()->customer->id,
        'document_date' => '2026-12-09',
        'valid_until' => '2027-01-08',
        'items' => [['product_id' => test()->product->id, 'quantity' => 2, 'unit_price' => 1_000_000]],
        ...$overrides,
    ];
}

function createDraft(array $overrides = []): Quotation
{
    return app(CreateQuotationDraft::class)->handle(draftData($overrides), test()->actor);
}

function sentQuotation(array $overrides = []): Quotation
{
    return app(SendQuotation::class)->handle(createDraft($overrides), test()->actor);
}

/**
 * @return array<string, mixed>
 */
function errorsFrom(Closure $callback): array
{
    try {
        $callback();
    } catch (ValidationException $exception) {
        return $exception->errors();
    }

    return [];
}

test('status transitions follow the contract', function (QuotationStatus $from, array $allowed) {
    foreach (QuotationStatus::cases() as $next) {
        expect($from->canTransitionTo($next))->toBe(in_array($next, $allowed, true), "{$from->value} to {$next->value}");
    }
})->with([
    'draft' => [QuotationStatus::Draft, [QuotationStatus::Sent]],
    'sent' => [QuotationStatus::Sent, [QuotationStatus::Approved, QuotationStatus::Rejected, QuotationStatus::Expired, QuotationStatus::Voided]],
    'approved' => [QuotationStatus::Approved, [QuotationStatus::Voided, QuotationStatus::Converted]],
    'converted' => [QuotationStatus::Converted, [QuotationStatus::Approved]],
    'rejected' => [QuotationStatus::Rejected, []],
    'expired' => [QuotationStatus::Expired, []],
    'voided' => [QuotationStatus::Voided, []],
]);

test('actions refuse illegal transitions', function (string $state, Closure $action) {
    $quotation = Quotation::factory()->{$state}()->create();
    $before = $quotation->fresh()->status;

    expect(fn () => $action($quotation, $this->actor))->toThrow(InvalidStatusTransition::class)
        ->and($quotation->fresh()->status)->toBe($before);
})->with(['sent', 'approved', 'rejected', 'expired', 'voided'])->with([
    'update' => [fn (Quotation $q) => app(UpdateQuotationDraft::class)->handle($q, draftData())],
    'delete' => [fn (Quotation $q) => app(DeleteQuotationDraft::class)->handle($q)],
    'send' => [fn (Quotation $q, User $u) => app(SendQuotation::class)->handle($q, $u)],
]);

test('approve, reject and void refuse a draft', function (Closure $action) {
    $draft = createDraft();

    expect(fn () => $action($draft, $this->actor))->toThrow(InvalidStatusTransition::class);
})->with([
    'approve' => [fn (Quotation $q, User $u) => app(ApproveQuotation::class)->handle($q, $u)],
    'reject' => [fn (Quotation $q, User $u) => app(RejectQuotation::class)->handle($q, $u)],
    'void' => [fn (Quotation $q, User $u) => app(VoidQuotation::class)->handle($q, $u, 'Reason')],
]);

test('a draft has no number or snapshot and its totals are calculated on the server', function () {
    $draft = createDraft(['subtotal' => 1, 'grand_total' => 1, 'number' => 'FAKE', 'status' => 'approved']);

    expect($draft->fresh())->status->toBe(QuotationStatus::Draft)->number->toBeNull()->customer_snapshot->toBeNull()
        ->subtotal->toBe(2_000_000)->grand_total->toBe(2_000_000)
        ->and($draft->items()->sole())->line_subtotal->toBe(2_000_000)->product_name->toBe('Trolley A')->position->toBe(1);
});

test('totals cover every discount and tax combination', function (array $options, array $expected) {
    $draft = createDraft($options);

    expect($draft->fresh()->only(['discount_amount', 'tax_base', 'vat_amount', 'income_tax23_amount', 'grand_total', 'amount_due']))
        ->toBe(array_combine(['discount_amount', 'tax_base', 'vat_amount', 'income_tax23_amount', 'grand_total', 'amount_due'], $expected));
})->with([
    'plain' => [[], [0, 2_000_000, 0, 0, 2_000_000, 2_000_000]],
    'vat' => [['apply_vat' => true], [0, 2_000_000, 220_000, 0, 2_220_000, 2_220_000]],
    'income tax' => [['apply_income_tax23' => true], [0, 2_000_000, 0, 40_000, 2_000_000, 1_960_000]],
    'fixed discount with both taxes' => [
        ['discount_type' => DiscountType::Nominal, 'discount_value' => '500000', 'apply_vat' => true, 'apply_income_tax23' => true],
        [500_000, 1_500_000, 165_000, 30_000, 1_665_000, 1_635_000],
    ],
    'percentage discount' => [['discount_type' => DiscountType::Percentage, 'discount_value' => '10'], [200_000, 1_800_000, 0, 0, 1_800_000, 1_800_000]],
]);

test('invalid drafts are rejected', function (Closure $overrides, string $errorKey) {
    expect(errorsFrom(fn () => createDraft($overrides())))->toHaveKey($errorKey)
        ->and(Quotation::query()->count())->toBe(0);
})->with([
    'inactive customer' => [fn () => ['customer_id' => Customer::factory()->inactive()->create()->id], 'customer_id'],
    'inactive product' => [fn () => ['items' => [['product_id' => Product::factory()->inactive()->create()->id, 'quantity' => 1, 'unit_price' => 1]]], 'items.0.product_id'],
    'no items' => [fn () => ['items' => []], 'items'],
    'zero quantity' => [fn () => ['items' => [['product_id' => test()->product->id, 'quantity' => 0, 'unit_price' => 1]]], 'items.0.quantity'],
    'validity before document date' => [fn () => ['valid_until' => '2026-12-08'], 'valid_until'],
    'fractional fixed discount' => [fn () => ['discount_type' => DiscountType::Nominal, 'discount_value' => '1.50'], 'discount_value'],
    'discount above subtotal' => [fn () => ['discount_type' => DiscountType::Nominal, 'discount_value' => '2000001'], 'discount_value'],
    'no tax rate on the date' => [fn () => ['document_date' => '2024-01-01', 'apply_vat' => true], 'apply_vat'],
]);

test('a draft keeps customers and products deactivated after they were added, but cannot be sent', function () {
    $draft = createDraft();
    $this->customer->update(['is_active' => false]);
    $this->product->update(['is_active' => false]);

    app(UpdateQuotationDraft::class)->handle($draft, draftData(['notes' => 'Updated']));

    expect($draft->fresh()->notes)->toBe('Updated')
        ->and(array_keys(errorsFrom(fn () => app(SendQuotation::class)->handle($draft, $this->actor))))->toBe(['customer_id', 'items.0.product_id'])
        ->and($draft->fresh())->status->toBe(QuotationStatus::Draft)->number->toBeNull();
});

test('sending assigns the number and snapshots that later master changes do not affect', function () {
    $quotation = sentQuotation(['apply_vat' => true]);

    $this->customer->update(['company_name' => 'PT Renamed']);
    $this->product->update(['name' => 'Renamed', 'standard_price' => 9]);

    expect($quotation->fresh())->number->toBe('QT-ACM/2026/12/001')->status->toBe(QuotationStatus::Sent)
        ->issued_by->toBe($this->actor->id)->vat_rate->toBe('11.00')->grand_total->toBe(2_220_000)
        ->and($quotation->fresh()->customer_snapshot['company_name'])->toBe('PT Original')
        ->and($quotation->items()->sole())->product_name->toBe('Trolley A')->unit_price->toBe(1_000_000);
});

test('sending takes the tax rate effective on the document date again', function () {
    $draft = createDraft(['apply_vat' => true]);
    TaxRate::factory()->vat('12.00')->create(['effective_from' => '2026-12-01']);

    $quotation = app(SendQuotation::class)->handle($draft, $this->actor);

    expect($quotation->vat_rate)->toBe('12.00')->and($quotation->vat_amount)->toBe(240_000);
});

test('a draft past its validity date cannot be sent and uses no number', function () {
    $draft = createDraft(['valid_until' => '2026-12-09']);
    $this->travelTo('2026-12-10 08:00:00');

    expect(errorsFrom(fn () => app(SendQuotation::class)->handle($draft, $this->actor)))->toHaveKey('valid_until')
        ->and($draft->fresh())->status->toBe(QuotationStatus::Draft)->number->toBeNull();
    $this->assertDatabaseCount('document_counters', 0);
});

test('today is the Jakarta date, also before 07:00', function () {
    $quotation = sentQuotation(['valid_until' => '2026-12-09']);
    $this->travelTo(Carbon::parse('2026-12-09 20:00:00', 'UTC'));

    expect(today()->toDateString())->toBe('2026-12-10')
        ->and(errorsFrom(fn () => app(ApproveQuotation::class)->handle($quotation, $this->actor)))->toHaveKey('valid_until')
        ->and(app(ExpireQuotations::class)->handle())->toBe(1);
});

test('approving records who approved and dispatches the event', function () {
    Event::fake([QuotationApproved::class]);

    $quotation = app(ApproveQuotation::class)->handle(sentQuotation(), $this->actor);

    expect($quotation)->status->toBe(QuotationStatus::Approved)->approved_by->toBe($this->actor->id)->approved_at->not->toBeNull();
    Event::assertDispatched(QuotationApproved::class, fn (QuotationApproved $event) => $event->quotation->is($quotation));
});

test('a quotation past its validity date cannot be approved', function () {
    $quotation = sentQuotation(['valid_until' => '2026-12-10']);
    Event::fake([QuotationApproved::class]);
    $this->travelTo('2026-12-11 08:00:00');

    expect(errorsFrom(fn () => app(ApproveQuotation::class)->handle($quotation, $this->actor)))->toHaveKey('valid_until')
        ->and($quotation->fresh()->status)->toBe(QuotationStatus::Sent);
    Event::assertNotDispatched(QuotationApproved::class);
});

test('expiring only affects sent quotations past their validity date', function () {
    $past = Quotation::factory()->sent()->create(['valid_until' => '2026-12-08']);
    $today = Quotation::factory()->sent()->create(['valid_until' => '2026-12-09']);
    $approved = Quotation::factory()->approved()->create(['valid_until' => '2026-12-01']);
    $draft = Quotation::factory()->create(['valid_until' => '2026-12-01']);

    $this->artisan('quotations:expire')->expectsOutput('Expired quotations: 1')->assertSuccessful();

    expect($past->fresh()->status)->toBe(QuotationStatus::Expired)
        ->and($today->fresh()->status)->toBe(QuotationStatus::Sent)
        ->and($approved->fresh()->status)->toBe(QuotationStatus::Approved)
        ->and($draft->fresh()->status)->toBe(QuotationStatus::Draft);
});

test('the expiry command is scheduled daily', function () {
    $event = collect(app(Schedule::class)->events())->first(fn ($event) => str_contains((string) $event->command, 'quotations:expire'));

    expect($event?->expression)->toBe('5 0 * * *');
});

test('voiding stores the reason and the number is not reused', function () {
    $quotation = app(VoidQuotation::class)->handle(sentQuotation(), $this->actor, 'Wrong price');

    expect($quotation)->status->toBe(QuotationStatus::Voided)->void_reason->toBe('Wrong price')->voided_by->toBe($this->actor->id)
        ->and(sentQuotation()->number)->toBe('QT-ACM/2026/12/002');
});

test('voiding requires a reason', function () {
    $quotation = sentQuotation();

    expect(errorsFrom(fn () => app(VoidQuotation::class)->handle($quotation, $this->actor, '  ')))->toHaveKey('void_reason');
});

test('rejecting stores an optional reason', function (?string $reason) {
    $quotation = app(RejectQuotation::class)->handle(sentQuotation(), $this->actor, $reason);

    expect($quotation)->status->toBe(QuotationStatus::Rejected)->rejection_reason->toBe($reason)->rejected_by->toBe($this->actor->id);
})->with([null, 'Too expensive']);

test('deleting a draft removes it and its items', function () {
    $draft = createDraft();

    app(DeleteQuotationDraft::class)->handle($draft);

    $this->assertDatabaseCount('quotations', 0);
    $this->assertDatabaseCount('quotation_items', 0);
});

test('duplicating keeps the discount type and value', function (DiscountType $type, string $value, int $amount) {
    $source = sentQuotation(['discount_type' => $type, 'discount_value' => $value]);

    $copy = app(DuplicateQuotation::class)->handle($source, $this->actor);

    expect($copy->fresh())->discount_type->toBe($type)->discount_value->toBe($source->fresh()->discount_value)
        ->discount_amount->toBe($amount);
})->with([
    'fixed' => [DiscountType::Nominal, '12345', 12_345],
    'percentage' => [DiscountType::Percentage, '12.5', 250_000],
]);

test('duplicating creates a new draft with current master data', function () {
    $source = sentQuotation(['discount_type' => DiscountType::Nominal, 'discount_value' => '1500000']);
    $this->product->update(['name' => 'Trolley B', 'standard_price' => 600_000]);
    $this->travelTo('2027-02-01');

    $copy = app(DuplicateQuotation::class)->handle($source, $this->actor);

    expect($copy)->status->toBe(QuotationStatus::Draft)->number->toBeNull()->discount_amount->toBe(1_200_000)->grand_total->toBe(0)
        ->and($copy->document_date->toDateString())->toBe('2027-02-01')
        ->and($copy->valid_until->toDateString())->toBe('2027-03-03')
        ->and($copy->items()->sole())->product_name->toBe('Trolley B')->unit_price->toBe(600_000);
});

test('status changes are written to the audit log', function () {
    $quotation = sentQuotation();
    app(VoidQuotation::class)->handle($quotation, $this->actor, 'Wrong');

    $activities = Activity::query()->inLog('audit')->forSubject($quotation)->whereIn('event', ['sent', 'voided'])->oldest('id')->get();

    expect($activities->pluck('event')->all())->toBe(['sent', 'voided'])
        ->and($activities[0]->causer->is($this->actor))->toBeTrue()
        ->and($activities[0]->attribute_changes['old']['status'])->toBe('draft')
        ->and($activities[0]->attribute_changes['attributes']['number'])->toBe('QT-ACM/2026/12/001')
        ->and($activities[1]->attribute_changes['attributes']['void_reason'])->toBe('Wrong');
});

test('duplicating fails when a product is no longer active', function () {
    $source = sentQuotation();
    $this->product->update(['is_active' => false]);

    expect(errorsFrom(fn () => app(DuplicateQuotation::class)->handle($source, $this->actor)))->toHaveKey('items.0.product_id')
        ->and(Quotation::query()->count())->toBe(1);
});

test('H1 sending a quotation is audited with old and new status, the number, the user and the time', function () {
    $quotation = sentQuotation();

    expectAuditTrail(auditEntry($quotation, 'sent'), $this->actor, ['status' => 'draft'], ['status' => 'sent', 'number' => 'QT-ACM/2026/12/001']);
});

test('H1 rejecting a quotation is audited with old and new status, the user and the time', function () {
    $quotation = app(RejectQuotation::class)->handle(sentQuotation(), $this->actor, 'Too expensive');

    expectAuditTrail(auditEntry($quotation, 'rejected'), $this->actor, ['status' => 'sent'], ['status' => 'rejected']);
});

test('H2 voiding a quotation is audited with the reason, old and new status, the user and the time', function () {
    $quotation = app(VoidQuotation::class)->handle(sentQuotation(), $this->actor, 'Wrong price');

    expectAuditTrail(auditEntry($quotation, 'voided'), $this->actor, ['status' => 'sent'], ['status' => 'voided', 'void_reason' => 'Wrong price']);
});
