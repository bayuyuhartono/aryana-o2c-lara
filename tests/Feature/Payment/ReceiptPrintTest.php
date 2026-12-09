<?php

use App\Domains\Payment\Actions\RejectPayment;
use App\Domains\Payment\Actions\VerifyPayment;
use App\Domains\Payment\Actions\VoidPayment;
use App\Domains\Payment\Models\Payment;
use App\Domains\Payment\Print\BuildReceiptPrintData;
use Illuminate\Foundation\Testing\RefreshDatabase;

require_once __DIR__.'/PaymentFixtures.php';

uses(RefreshDatabase::class);

beforeEach(function () {
    app()->setLocale('id');
    $this->s = paymentScenario();
    config(['company.name' => 'PT Contoh Maju', 'company.address' => 'Jl. Kop No. 1']);
    $this->first = verifiedPayment($this->s, $this->s['inv1'], 444_000, ['reference' => 'TRX-1', 'method' => 'transfer']);
});

function receiptText(string $view, array $data): string
{
    return preg_replace('/\s+/', ' ', strip_tags(preg_replace('/<style.*?<\/style>|<script.*?<\/script>/s', '', view($view, $data)->render())));
}

test('the dot matrix receipt shows the receipt number, the amount in figures and in words', function () {
    $response = $this->actingAs($this->s['finance'])->get(route('payments.receipt', $this->first))->assertOk();

    expect($response->headers->get('Content-Type'))->toContain('text/html');
    $response->assertSee('KWITANSI')->assertSee('KW-ACM/2026/12/001')->assertSee('PT Contoh Maju')->assertSee('10/12/2026')
        ->assertSee('Telah terima dari')->assertSee('Rp 444.000')->assertSee('empat ratus empat puluh empat ribu rupiah')
        ->assertSee($this->s['inv1']->number)->assertSee('cicilan ke-1')->assertSee('TRX-1')->assertSee('Transfer bank')
        ->assertSee('window.print()', false)->assertDontSee('<aside', false)->assertDontSee('DIBATALKAN');
});

test('the A4 receipt streams an inline PDF named after the receipt number', function () {
    $response = $this->actingAs($this->s['finance'])->get(route('payments.receipt', ['payment' => $this->first, 'mode' => 'a4']))->assertOk();

    expect($response->headers->get('Content-Type'))->toContain('application/pdf')
        ->and($response->headers->get('Content-Disposition'))->toContain('inline')->toContain('KW-ACM-2026-12-001.pdf')
        ->and(substr($response->getContent(), 0, 4))->toBe('%PDF');
});

test('an unknown or malformed mode falls back to dot matrix', function (mixed $mode) {
    $response = $this->actingAs($this->s['finance'])->get(route('payments.receipt', ['payment' => $this->first, 'mode' => $mode]))->assertOk();

    expect($response->headers->get('Content-Type'))->toContain('text/html');
})->with(['unknown' => 'wide', 'array' => [['a4']]]);

test('the receipt says settlement and the payment number for the payment that closes the invoice', function () {
    $second = verifiedPayment($this->s, $this->s['inv1'], 666_000);
    $data = app(BuildReceiptPrintData::class)->handle($second);

    expect($data)->toMatchArray(['amount' => 666_000, 'installment_number' => 2, 'is_settlement' => true, 'number' => 'KW-ACM/2026/12/002'])
        ->and(app(BuildReceiptPrintData::class)->handle($this->first))->toMatchArray(['installment_number' => 1, 'is_settlement' => false]);

    $this->actingAs($this->s['finance'])->get(route('payments.receipt', $second))->assertSee('pelunasan')
        ->assertSee('enam ratus enam puluh enam ribu rupiah');
});

test('both modes print the same content', function () {
    $data = ['doc' => app(BuildReceiptPrintData::class)->handle($this->first)];

    foreach (['payment.receipt-dot-matrix', 'payment.receipt-a4'] as $view) {
        expect(receiptText($view, $data))->toContain('KW-ACM/2026/12/001')->toContain('444.000')->toContain('empat ratus empat puluh empat ribu rupiah')
            ->toContain($this->s['inv1']->number)->toContain('Telah terima dari');
    }
});

test('a voided receipt is printed with the cancelled mark and its reason, in both modes', function () {
    $voided = app(VoidPayment::class)->handle($this->first, $this->s['finance'], 'Bounced cheque');
    $this->actingAs($this->s['finance']);

    $this->get(route('payments.receipt', $voided))->assertOk()->assertSee('DIBATALKAN')->assertSee('Bounced cheque')->assertSee('KW-ACM/2026/12/001');
    expect(receiptText('payment.receipt-a4', ['doc' => app(BuildReceiptPrintData::class)->handle($voided)]))->toContain('DIBATALKAN')->toContain('Bounced cheque')
        ->and($this->get(route('payments.receipt', ['payment' => $voided, 'mode' => 'a4']))->headers->get('Content-Type'))->toContain('application/pdf');
});

test('pending and rejected payments have no receipt and no print buttons', function (string $state) {
    $payment = pendingPayment($this->s, $this->s['inv1'], 1_000);

    if ($state === 'rejected') {
        $payment = app(RejectPayment::class)->handle($payment, $this->s['finance'], 'No');
    }

    $this->actingAs($this->s['finance']);
    $this->get(route('payments.receipt', $payment))->assertForbidden();
    $this->get(route('payments.receipt', ['payment' => $payment, 'mode' => 'a4']))->assertForbidden();
    $this->get(route('payments.show', $payment))->assertOk()->assertDontSee(route('payments.receipt', $payment));
})->with(['pending', 'rejected']);

test('the receipt buttons show on a verified payment', function () {
    $this->actingAs($this->s['finance'])->get(route('payments.show', $this->first))->assertSee('Cetak Kwitansi Dot Matrix')->assertSee('Cetak Kwitansi PDF (A4)')
        ->assertSee(route('payments.receipt', ['payment' => $this->first, 'mode' => 'a4']));
});

test('only roles with payment.print can print a receipt', function (string $key, bool $allowed) {
    $this->actingAs($this->s[$key]);

    $this->get(route('payments.receipt', $this->first))->assertStatus($allowed ? 200 : 403);
    $this->get(route('payments.receipt', ['payment' => $this->first, 'mode' => 'a4']))->assertStatus($allowed ? 200 : 403);
})->with([
    'finance' => ['finance', true],
    'sales' => ['sales', false],
    'management' => ['management', false],
    'ppic' => ['ppic', false],
]);

test('guests are sent to login', function () {
    $this->get(route('payments.receipt', $this->first))->assertRedirect(route('login'));
});

test('the receipt of another invoice does not leak into the numbering of this one', function () {
    $other = verifiedPayment($this->s, $this->s['inv2'], 100_000);

    expect(app(BuildReceiptPrintData::class)->handle($other))->toMatchArray(['installment_number' => 1, 'is_settlement' => false])
        ->and(Payment::query()->count())->toBe(2);
});

test('the label reads once: "cicilan ke-n" for a partial payment and "pelunasan" for the last one, never doubled', function () {
    $second = verifiedPayment($this->s, $this->s['inv1'], 666_000);
    $this->actingAs($this->s['finance']);

    foreach ([[$this->first, 'cicilan ke-1'], [$second, 'pelunasan']] as [$payment, $label]) {
        $dotMatrix = $this->get(route('payments.receipt', $payment))->getContent();
        $a4 = receiptText('payment.receipt-a4', ['doc' => app(BuildReceiptPrintData::class)->handle($payment)]);

        expect(preg_replace('/\s+/', ' ', strip_tags($dotMatrix)))->toContain($label)->not->toContain('pembayaran pembayaran')->not->toContain('sebagian')
            ->and($a4)->toContain($label)->not->toContain('pembayaran pembayaran');
    }
});

test('settlement and position follow the order of verification, not the order of recording', function () {
    $s = paymentScenario();
    $recordedFirst = pendingPayment($s, $s['inv1'], 444_000);
    $recordedSecond = pendingPayment($s, $s['inv1'], 666_000);

    // The larger one is verified first, so it is the first receipt although it was recorded second.
    $this->travelTo('2026-12-10 11:00:00');
    app(VerifyPayment::class)->handle($recordedSecond, $s['finance']);
    $this->travelTo('2026-12-10 11:00:05');
    app(VerifyPayment::class)->handle($recordedFirst, $s['finance']);

    $first = app(BuildReceiptPrintData::class)->handle($recordedSecond->fresh());
    $last = app(BuildReceiptPrintData::class)->handle($recordedFirst->fresh());

    expect($first)->toMatchArray(['installment_number' => 1, 'is_settlement' => false, 'amount' => 666_000])
        ->and($last)->toMatchArray(['installment_number' => 2, 'is_settlement' => true, 'amount' => 444_000]);

    $this->actingAs($s['finance']);
    $this->get(route('payments.receipt', $recordedSecond))->assertSee('cicilan ke-1')->assertDontSee('pelunasan');
    $this->get(route('payments.receipt', $recordedFirst))->assertSee('pelunasan')->assertDontSee('cicilan ke-');
});

test('payments verified in the same second are ordered by id', function () {
    $s = paymentScenario();
    $a = pendingPayment($s, $s['inv1'], 444_000);
    $b = pendingPayment($s, $s['inv1'], 666_000);

    // Time stands still inside the test, so both verifications get the same verified_at.
    app(VerifyPayment::class)->handle($b, $s['finance']);
    app(VerifyPayment::class)->handle($a, $s['finance']);

    expect($a->fresh()->verified_at->equalTo($b->fresh()->verified_at))->toBeTrue()
        ->and(app(BuildReceiptPrintData::class)->handle($a->fresh()))->toMatchArray(['installment_number' => 1, 'is_settlement' => false])
        ->and(app(BuildReceiptPrintData::class)->handle($b->fresh()))->toMatchArray(['installment_number' => 2, 'is_settlement' => true]);
});

test('a payment voided later still counts for the receipts verified after it, so a reprint never changes', function () {
    $s = paymentScenario();
    $steps = [];

    foreach ([400_000, 300_000, 410_000] as $index => $amount) {
        $this->travelTo("2026-12-10 12:00:0{$index}");
        $steps[] = verifiedPayment($s, $s['inv1'], $amount);
    }

    $present = fn (Payment $payment): array => app(BuildReceiptPrintData::class)->handle($payment->fresh());
    $before = array_map($present, $steps);

    $this->travelTo('2026-12-10 12:30:00');
    app(VoidPayment::class)->handle($steps[1], $s['finance'], 'Bounced');

    // Same positions as when they were verified: 1st, 2nd, and the third one settled the invoice.
    expect(array_map(fn (array $data): array => [$data['installment_number'], $data['is_settlement']], $before))->toBe([[1, false], [2, false], [3, true]]);
    foreach ($steps as $index => $payment) {
        expect($present($payment)['installment_number'])->toBe($before[$index]['installment_number'])
            ->and($present($payment)['is_settlement'])->toBe($before[$index]['is_settlement']);
    }

    expect($present($steps[1])['voided'])->not->toBeNull();
    $this->actingAs($s['finance'])->get(route('payments.receipt', $steps[1]))->assertSee('DIBATALKAN')->assertSee('cicilan ke-2');
});

test('both payments voided afterwards: the second receipt is still the second', function () {
    $s = paymentScenario();
    $this->travelTo('2026-12-10 12:00:00');
    $a = verifiedPayment($s, $s['inv1'], 444_000);
    $this->travelTo('2026-12-10 12:00:10');
    $b = verifiedPayment($s, $s['inv1'], 666_000);
    $this->travelTo('2026-12-10 13:00:00');
    app(VoidPayment::class)->handle($a, $s['finance'], 'Wrong');
    app(VoidPayment::class)->handle($b, $s['finance'], 'Wrong');

    expect(app(BuildReceiptPrintData::class)->handle($b->fresh()))->toMatchArray(['installment_number' => 2, 'is_settlement' => true])
        ->and(app(BuildReceiptPrintData::class)->handle($a->fresh()))->toMatchArray(['installment_number' => 1, 'is_settlement' => false]);
});

test('a payment voided before the next one was verified does not count for it', function () {
    $s = paymentScenario();
    $this->travelTo('2026-12-10 12:00:00');
    $a = verifiedPayment($s, $s['inv1'], 444_000);
    $this->travelTo('2026-12-10 12:10:00');
    app(VoidPayment::class)->handle($a, $s['finance'], 'Wrong');
    $this->travelTo('2026-12-10 12:20:00');
    $b = verifiedPayment($s, $s['inv1'], 666_000);

    expect(app(BuildReceiptPrintData::class)->handle($b->fresh()))->toMatchArray(['installment_number' => 1, 'is_settlement' => false])
        ->and(app(BuildReceiptPrintData::class)->handle($a->fresh()))->toMatchArray(['installment_number' => 1, 'is_settlement' => false]);
});

test('a payment voided after the next one was verified does not change that receipt when it is printed again', function () {
    $s = paymentScenario();
    $this->travelTo('2026-12-10 12:00:00');
    $a = verifiedPayment($s, $s['inv1'], 444_000);
    $this->travelTo('2026-12-10 12:10:00');
    $b = verifiedPayment($s, $s['inv1'], 666_000);
    $this->actingAs($s['finance']);
    $first = $this->get(route('payments.receipt', $b))->getContent();

    $this->travelTo('2026-12-10 12:20:00');
    app(VoidPayment::class)->handle($a, $s['finance'], 'Wrong');
    $again = $this->get(route('payments.receipt', $b))->getContent();

    expect(app(BuildReceiptPrintData::class)->handle($b->fresh()))->toMatchArray(['installment_number' => 2, 'is_settlement' => true])
        ->and(preg_replace('/\s+/', ' ', strip_tags($again)))->toBe(preg_replace('/\s+/', ' ', strip_tags($first)));
});

test('a voided settlement receipt still says settlement', function () {
    $s = paymentScenario();
    $this->travelTo('2026-12-10 12:00:00');
    $first = verifiedPayment($s, $s['inv1'], 444_000);
    $this->travelTo('2026-12-10 12:00:09');
    $closing = verifiedPayment($s, $s['inv1'], 666_000);
    app(VoidPayment::class)->handle($closing, $s['finance'], 'Bounced');

    expect(app(BuildReceiptPrintData::class)->handle($closing->fresh()))->toMatchArray(['installment_number' => 2, 'is_settlement' => true])
        ->and(app(BuildReceiptPrintData::class)->handle($first->fresh()))->toMatchArray(['installment_number' => 1, 'is_settlement' => false]);
});
