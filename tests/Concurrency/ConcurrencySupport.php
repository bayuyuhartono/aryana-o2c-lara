<?php

use App\Domains\Access\Enums\DefaultRole;
use App\Domains\Customer\Models\Customer;
use App\Domains\Delivery\Actions\CreateDeliveryNoteDraft;
use App\Domains\Delivery\Actions\IssueDeliveryNote;
use App\Domains\Delivery\Models\DeliveryNote;
use App\Domains\Product\Models\Product;
use App\Domains\PurchaseOrder\Actions\CreatePurchaseOrderDraft;
use App\Domains\PurchaseOrder\Actions\IssuePurchaseOrder;
use App\Domains\PurchaseOrder\Models\PurchaseOrder;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Database\Seeders\TaxRateSeeder;
use Illuminate\Process\Pool;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Process;

/**
 * Shared harness for the concurrency tests, loaded with require_once.
 *
 * The tests COMMIT real data into a database of their own, "<DB_DATABASE>_concurrency" (created and
 * migrated here, never inside a transaction), then start up to MAX_PROCESSES PHP processes that all run
 * tests/Concurrency/worker.php at the same instant. The invariants are checked in the database afterwards.
 */
const CONCURRENCY_MAX_PROCESSES = 4;

/**
 * Point the connection at the concurrency database, migrate it once per run and empty it before each test.
 */
function prepareConcurrencyDatabase(): string
{
    static $migrated = false;

    $name = concurrencyDatabaseName();
    $connection = config('database.default');

    if (! $migrated) {
        $admin = new PDO(sprintf('mysql:host=%s;port=%s', config("database.connections.{$connection}.host"), config("database.connections.{$connection}.port")), config("database.connections.{$connection}.username"), config("database.connections.{$connection}.password"));
        $admin->exec("CREATE DATABASE IF NOT EXISTS `{$name}` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
    }

    config(["database.connections.{$connection}.database" => $name]);
    DB::purge($connection);

    if (! $migrated) {
        Artisan::call('migrate:fresh', ['--force' => true]);
        $migrated = true;
    }

    DB::statement('SET FOREIGN_KEY_CHECKS=0');
    foreach (DB::select('SHOW TABLES') as $row) {
        $table = array_values((array) $row)[0];

        if ($table !== 'migrations') {
            DB::table($table)->truncate();
        }
    }
    DB::statement('SET FOREIGN_KEY_CHECKS=1');

    test()->seed([RoleSeeder::class, TaxRateSeeder::class]);

    return $name;
}

function concurrencyDatabaseName(): string
{
    $base = (string) env('DB_DATABASE', 'acm_o2c_test');

    return str_ends_with($base, '_concurrency') ? $base : $base.'_concurrency';
}

/**
 * Run the jobs as parallel worker processes released together, and return their decoded outcomes in order.
 *
 * @param  list<array<string, mixed>>  $jobs  action, id, actor_id and optional data/reason
 * @return list<array{ok: bool, result?: mixed, exception?: string, message?: string}>
 */
function runConcurrently(array $jobs): array
{
    expect(count($jobs))->toBeLessThanOrEqual(CONCURRENCY_MAX_PROCESSES);

    $connection = config('database.default');
    $barrierDir = sys_get_temp_dir().'/acm-concurrency-'.bin2hex(random_bytes(6));
    mkdir($barrierDir);
    $environment = [
        'APP_ENV' => 'testing',
        'DB_CONNECTION' => $connection,
        'DB_HOST' => (string) config("database.connections.{$connection}.host"),
        'DB_PORT' => (string) config("database.connections.{$connection}.port"),
        'DB_DATABASE' => concurrencyDatabaseName(),
        'DB_USERNAME' => (string) config("database.connections.{$connection}.username"),
        'DB_PASSWORD' => (string) config("database.connections.{$connection}.password"),
        'DB_URL' => '',
        'CACHE_STORE' => 'array',
        'SESSION_DRIVER' => 'array',
        'QUEUE_CONNECTION' => 'sync',
        'BCRYPT_ROUNDS' => '4',
    ];

    $results = Process::pool(function (Pool $pool) use ($jobs, $barrierDir, $environment): void {
        foreach ($jobs as $index => $job) {
            $pool->as((string) $index)
                ->path(base_path())
                ->timeout(120)
                ->env($environment)
                ->command([PHP_BINARY, 'tests/Concurrency/worker.php', json_encode([...$job, 'index' => $index, 'barrier_dir' => $barrierDir], JSON_THROW_ON_ERROR)]);
        }
    })->start();

    // Readiness barrier: release the workers only when every one of them has booted, so the time
    // spent starting PHP never decides who gets the lock first.
    $deadline = microtime(true) + 60;

    while (count(glob("{$barrierDir}/ready-*")) < count($jobs) && microtime(true) < $deadline && $results->running()->isNotEmpty()) {
        usleep(10_000);
    }

    expect(count(glob("{$barrierDir}/ready-*")))->toBe(count($jobs), 'Not every worker became ready.');
    touch("{$barrierDir}/go");
    $results = $results->wait();
    array_map(unlink(...), glob("{$barrierDir}/*"));
    rmdir($barrierDir);

    $decoded = array_map(function (int $index) use ($results): array {
        $process = $results[(string) $index];
        $line = collect(explode("\n", $process->output()))->first(fn (string $line): bool => str_starts_with($line, 'RESULT:'));

        expect($line)->not->toBeNull('Worker '.$index.' produced no result. Output: '.$process->output().' Error: '.$process->errorOutput());

        return json_decode(substr($line, 7), true, flags: JSON_THROW_ON_ERROR);
    }, array_keys($jobs));

    return $decoded;
}

/**
 * @return array{finance: User, ppic: User, sales: User, customer: Customer, product: Product}
 */
function concurrencyActors(): array
{
    return [
        'finance' => User::factory()->create()->assignRole(DefaultRole::Finance->value),
        'ppic' => User::factory()->create()->assignRole(DefaultRole::Ppic->value),
        'sales' => User::factory()->create()->assignRole(DefaultRole::Sales->value),
        'customer' => Customer::factory()->create(),
        'product' => Product::factory()->create(),
    ];
}

/**
 * @param  array<string, mixed>  $actors  from concurrencyActors()
 * @param  array<string, mixed>  $overrides
 */
function concurrencyDraftOrder(array $actors, int $quantity = 10, array $overrides = []): PurchaseOrder
{
    return app(CreatePurchaseOrderDraft::class)->handle([
        'customer_id' => $actors['customer']->id,
        'document_date' => today()->toDateString(),
        'payment_term_days' => 14,
        'apply_vat' => true,
        'items' => [['product_id' => $actors['product']->id, 'quantity' => $quantity, 'unit_price' => 1_000_000]],
        ...$overrides,
    ], $actors['sales']);
}

/**
 * @param  array<string, mixed>  $actors
 */
function concurrencyIssuedOrder(array $actors, int $quantity = 10): PurchaseOrder
{
    return app(IssuePurchaseOrder::class)->handle(concurrencyDraftOrder($actors, $quantity), $actors['sales']);
}

/**
 * @param  array<string, mixed>  $actors
 */
function concurrencyDraftNote(array $actors, PurchaseOrder $order, int $quantity): DeliveryNote
{
    return app(CreateDeliveryNoteDraft::class)->handle($order, [
        'document_date' => today()->toDateString(),
        'shipping_address' => 'Jl. Tujuan 1',
        'items' => [['purchase_order_item_id' => $order->items()->firstOrFail()->id, 'quantity' => $quantity]],
    ], $actors['ppic']);
}

/**
 * @param  array<string, mixed>  $actors
 */
function concurrencyIssuedNote(array $actors, PurchaseOrder $order, int $quantity): DeliveryNote
{
    return app(IssueDeliveryNote::class)->handle(concurrencyDraftNote($actors, $order, $quantity), $actors['ppic']);
}

/**
 * @param  list<array{ok: bool}>  $outcomes
 */
function concurrencySuccessCount(array $outcomes): int
{
    return count(array_filter($outcomes, fn (array $outcome): bool => $outcome['ok']));
}
