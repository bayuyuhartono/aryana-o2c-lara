<?php

use App\Domains\Shared\Models\TaxRate;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Activitylog\Models\Activity;

uses(RefreshDatabase::class);

test('perubahan tarif pajak tercatat dengan nilai lama, nilai baru, dan user pelaku', function () {
    $taxRate = TaxRate::factory()->vat('11.00')->create();
    $finance = User::factory()->create();

    $this->actingAs($finance);
    $taxRate->update(['rate' => '12.00']);

    $activity = Activity::query()->inLog('audit')->forEvent('updated')->sole();

    expect($activity->causer->is($finance))->toBeTrue()
        ->and($activity->subject->is($taxRate))->toBeTrue()
        ->and($activity->created_at)->not->toBeNull()
        ->and($activity->attribute_changes['old'])->toBe(['rate' => '11.00'])
        ->and($activity->attribute_changes['attributes'])->toBe(['rate' => '12.00']);
});

test('simpan tanpa perubahan tidak menambah audit log', function () {
    $taxRate = TaxRate::factory()->create();

    $taxRate->update(['rate' => $taxRate->rate]);

    expect(Activity::query()->forEvent('updated')->count())->toBe(0);
});
