<?php

use App\Domains\Access\Enums\DefaultRole;
use App\Domains\Delivery\Actions\VoidDeliveryNote;
use App\Domains\Delivery\Models\DeliveryNote;
use App\Domains\Delivery\Print\BuildDeliveryNotePrintData;
use App\Domains\PurchaseOrder\Models\PurchaseOrder;
use App\Domains\Shared\Print\PrintResponder;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    app()->setLocale('id');
    $this->travelTo('2026-12-09 10:00:00');
    $this->seed(RoleSeeder::class);
    config(['company.name' => 'PT Contoh Maju', 'company.address' => 'Jl. Kop No. 1', 'company.npwp' => '01.234.567.8-901.000']);
    $this->order = PurchaseOrder::factory()->issued()->create(['number' => 'PO-ACM/2026/12/001', 'customer_po_number' => 'CUST-PO-77']);
    $this->note = DeliveryNote::factory()->issued()->create([
        'purchase_order_id' => $this->order->id, 'number' => 'SJ-ACM/2026/12/001', 'shipping_address' => 'Jl. Gudang Tujuan 9',
        'vehicle_number' => 'B 1234 XYZ', 'driver_name' => 'Pak Budi', 'recipient_name' => 'Bu Sari', 'notes' => 'Handle with care',
    ]);
    $this->ppic = User::factory()->create()->assignRole(DefaultRole::Ppic->value);
});

test('the dot matrix page is HTML without the app layout and opens the print dialog', function () {
    $response = $this->actingAs($this->ppic)->get(route('delivery-notes.print', $this->note))->assertOk();

    expect($response->headers->get('Content-Type'))->toContain('text/html');
    $response->assertSee('SURAT JALAN')->assertSee('SJ-ACM/2026/12/001')->assertSee('PO-ACM/2026/12/001')->assertSee('CUST-PO-77')
        ->assertSee('Jl. Gudang Tujuan 9')->assertSee('B 1234 XYZ')->assertSee('Pak Budi')->assertSee('Bu Sari')->assertSee('PT Contoh Maju')->assertSee('09/12/2026')
        ->assertSee('window.print()', false)->assertSee('dm-toolbar', false)->assertSee('Pengirim')->assertSee('Penerima')
        ->assertDontSee('<aside', false)->assertDontSee('DIBATALKAN')->assertSee('dot-matrix', false)
        ->assertSee('href="'.asset('favicon.svg').'" type="image/svg+xml"', false);
});

test('mode dot-matrix is the default, and an unknown or malformed mode falls back to it', function (mixed $mode) {
    $response = $this->actingAs($this->ppic)->get(route('delivery-notes.print', ['deliveryNote' => $this->note, 'mode' => $mode]))->assertOk();

    expect($response->headers->get('Content-Type'))->toContain('text/html');
})->with(['unknown' => 'landscape', 'array' => [['a4']], 'empty' => '']);

test('the A4 mode streams an inline PDF named after the document', function () {
    $response = $this->actingAs($this->ppic)->get(route('delivery-notes.print', ['deliveryNote' => $this->note, 'mode' => 'a4']))->assertOk();

    expect($response->headers->get('Content-Type'))->toContain('application/pdf')
        ->and($response->headers->get('Content-Disposition'))->toContain('inline')->toContain('SJ-ACM-2026-12-001.pdf')
        ->and(substr($response->getContent(), 0, 4))->toBe('%PDF');
});

test('the filename replaces slashes', function () {
    expect(PrintResponder::filename('SJ-ACM/2026/12/001'))->toBe('SJ-ACM-2026-12-001.pdf');
});

test('both modes show the same content and no price', function () {
    $data = ['doc' => app(BuildDeliveryNotePrintData::class)->handle($this->note)];
    $texts = fn (string $html): string => preg_replace('/\s+/', ' ', strip_tags(preg_replace('/<style.*?<\/style>|<script.*?<\/script>/s', '', $html)));

    foreach (['delivery-note.print-dot-matrix', 'delivery-note.print-a4'] as $view) {
        $text = $texts(view($view, $data)->render());

        expect($text)->toContain('SJ-ACM/2026/12/001')->toContain('PO-ACM/2026/12/001')->toContain($this->note->items()->first()->product_name)
            ->toContain('Jl. Gudang Tujuan 9')->toContain('Pak Budi')->toContain('Sopir')
            ->not->toContain('Rp')->not->toContain('Harga')->not->toContain('Subtotal');
    }
});

test('the quantities on the printout come from the delivery note lines', function () {
    $data = app(BuildDeliveryNotePrintData::class)->handle($this->note);
    $line = $this->note->items()->first();

    expect($data['items'])->toBe([['no' => 1, 'code' => $line->product_code, 'name' => $line->product_name, 'quantity' => $line->quantity, 'notes' => null]])
        ->and($data['customer']['address'])->toBe('Jl. Gudang Tujuan 9')
        ->and($data['voided'])->toBeNull();
});

test('a voided note is printed with the cancelled mark and its reason, in both modes', function () {
    $voided = DeliveryNote::factory()->voided()->create(['purchase_order_id' => $this->order->id, 'number' => 'SJ-ACM/2026/12/002']);
    $voided->forceFill(['void_reason' => 'Wrong goods loaded'])->save();
    $this->actingAs($this->ppic);

    $this->get(route('delivery-notes.print', $voided))->assertOk()->assertSee('DIBATALKAN')->assertSee('Wrong goods loaded');

    $html = view('delivery-note.print-a4', ['doc' => app(BuildDeliveryNotePrintData::class)->handle($voided)])->render();
    expect($html)->toContain('DIBATALKAN')->toContain('Wrong goods loaded');
    expect($this->get(route('delivery-notes.print', ['deliveryNote' => $voided, 'mode' => 'a4']))->headers->get('Content-Type'))->toContain('application/pdf');
});

test('a note voided through the action prints as cancelled', function () {
    $note = app(VoidDeliveryNote::class)->handle($this->note, $this->ppic, 'Cancelled by customer');

    $this->actingAs($this->ppic)->get(route('delivery-notes.print', $note))->assertSee('DIBATALKAN')->assertSee('Cancelled by customer');
});

test('a draft note cannot be printed and has no print buttons', function () {
    $draft = DeliveryNote::factory()->create(['purchase_order_id' => $this->order->id]);
    $this->actingAs($this->ppic);

    $this->get(route('delivery-notes.print', $draft))->assertForbidden();
    $this->get(route('delivery-notes.print', ['deliveryNote' => $draft, 'mode' => 'a4']))->assertForbidden();
    $this->get(route('delivery-notes.show', $draft))->assertOk()->assertDontSee(route('delivery-notes.print', $draft));
});

test('the print buttons follow the status and the print permission', function () {
    $this->actingAs($this->ppic)->get(route('delivery-notes.show', $this->note))->assertSee('Cetak Dot Matrix')->assertSee('Cetak PDF (A4)')
        ->assertSee(route('delivery-notes.print', ['deliveryNote' => $this->note, 'mode' => 'a4']));
});

test('only roles with delivery.print can print', function (DefaultRole $role, bool $allowed) {
    $this->actingAs(User::factory()->create()->assignRole($role->value));

    $this->get(route('delivery-notes.print', $this->note))->assertStatus($allowed ? 200 : 403);
    $this->get(route('delivery-notes.print', ['deliveryNote' => $this->note, 'mode' => 'a4']))->assertStatus($allowed ? 200 : 403);

    if (! $allowed) {
        $this->get(route('delivery-notes.show', $this->note))->assertDontSee('Cetak Dot Matrix');
    }
})->with([
    'ppic' => [DefaultRole::Ppic, true],
    'super admin' => [DefaultRole::SuperAdmin, true],
    'finance' => [DefaultRole::Finance, false],
    'sales' => [DefaultRole::Sales, false],
    'management' => [DefaultRole::Management, false],
]);

test('guests are sent to login', function () {
    $this->get(route('delivery-notes.print', $this->note))->assertRedirect(route('login'));
});
