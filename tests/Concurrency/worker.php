<?php

/**
 * One contender of a concurrency test. Boots the application, signals it is ready and waits for the
 * "go" file (the readiness barrier, so every process hits the database at the same moment), runs ONE domain action and prints a
 * single "RESULT:{json}" line. A domain failure (validation, status transition) is a normal outcome and
 * is reported as ok=false; the test decides what is acceptable.
 *
 * Usage: php tests/Concurrency/worker.php '<json job>'
 */

use App\Domains\Delivery\Actions\IssueDeliveryNote;
use App\Domains\Delivery\Models\DeliveryNote;
use App\Domains\Invoice\Actions\IssueInvoice;
use App\Domains\Invoice\Models\Invoice;
use App\Domains\Payment\Actions\VerifyPayment;
use App\Domains\Payment\Models\Payment;
use App\Domains\PurchaseOrder\Actions\IssuePurchaseOrder;
use App\Domains\PurchaseOrder\Actions\RevisePurchaseOrder;
use App\Domains\PurchaseOrder\Models\PurchaseOrder;
use App\Models\User;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Arr;
use Illuminate\Validation\ValidationException;

require __DIR__.'/../../vendor/autoload.php';

$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

/** @var array{action: string, id: int, actor_id: int, index: int, barrier_dir: string, data?: array<string, mixed>, reason?: string} $job */
$job = json_decode($argv[1], true, flags: JSON_THROW_ON_ERROR);
$actor = User::query()->findOrFail($job['actor_id']);

// Readiness barrier: announce that this process is booted, then wait for the test to release everyone at once.
file_put_contents("{$job['barrier_dir']}/ready-{$job['index']}", '1');

$deadline = microtime(true) + 60;

while (! file_exists("{$job['barrier_dir']}/go")) {
    if (microtime(true) > $deadline) {
        echo 'RESULT:'.json_encode(['ok' => false, 'exception' => RuntimeException::class, 'message' => 'Timed out waiting for the go signal.']).PHP_EOL;
        exit(1);
    }

    usleep(200);
}

try {
    $result = match ($job['action']) {
        'issue_purchase_order' => app(IssuePurchaseOrder::class)->handle(PurchaseOrder::query()->findOrFail($job['id']), $actor)->number,
        'issue_delivery_note' => app(IssueDeliveryNote::class)->handle(DeliveryNote::query()->findOrFail($job['id']), $actor)->number,
        'issue_invoice' => app(IssueInvoice::class)->handle(Invoice::query()->findOrFail($job['id']), $actor)->number,
        'verify_payment' => app(VerifyPayment::class)->handle(Payment::query()->findOrFail($job['id']), $actor)->receipt_number,
        'revise_purchase_order' => app(RevisePurchaseOrder::class)->handle(PurchaseOrder::query()->findOrFail($job['id']), $job['data'], $job['reason'] ?? 'Concurrency test', $actor)->revision,
    };

    echo 'RESULT:'.json_encode(['ok' => true, 'result' => $result]).PHP_EOL;
} catch (Throwable $exception) {
    echo 'RESULT:'.json_encode([
        'ok' => false,
        'exception' => $exception::class,
        'message' => $exception instanceof ValidationException ? implode(' | ', Arr::flatten($exception->errors())) : $exception->getMessage(),
    ]).PHP_EOL;
}
