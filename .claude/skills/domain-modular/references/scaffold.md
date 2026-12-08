# Scaffold domain baru — langkah & template

Contoh memakai domain `Order`. Ganti nama sesuai domain.

## 0. Cek dulu

- Pastikan domain belum ada: `ls app/Domains`.
- Pastikan namanya tidak tumpang tindih dengan domain lain (mis. `Billing` vs `Invoice`). Kalau ragu, tanya user.

## 1. Service provider

```bash
php artisan make:provider 'App\Domains\Order\OrderServiceProvider' --no-interaction
```

Artisan otomatis menambahkannya ke `bootstrap/providers.php` — cek hasilnya.

```php
<?php

namespace App\Domains\Order;

use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;

class OrderServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Route::middleware('web')
            ->group(__DIR__.'/routes.php');
    }
}
```

Event listener lintas domain: Laravel auto-discovery hanya memindai `app/Listeners`. Daftarkan listener domain di `boot()` provider domain **pemilik listener**:

```php
Event::listen(OrderConfirmed::class, CreateInvoiceForConfirmedOrder::class);
```

## 2. routes.php

```php
<?php

use App\Domains\Order\Http\Controllers\OrderController;
use Illuminate\Support\Facades\Route;

Route::middleware('auth')->group(function (): void {
    Route::resource('orders', OrderController::class);
});
```

Pakai nama route (`orders.index`, dst.) — `Route::resource` sudah membuatnya. Sesuaikan middleware `auth` kalau halaman memang publik.

## 3. Model

```bash
php artisan make:model 'App\Domains\Order\Models\Order' --no-interaction
```

```php
<?php

namespace App\Domains\Order\Models;

use App\Domains\Order\Enums\OrderStatus;
use Database\Factories\Order\OrderFactory;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

#[UseFactory(OrderFactory::class)]
class Order extends Model
{
    /** @use HasFactory<OrderFactory> */
    use HasFactory;

    protected $fillable = [
        'customer_id',
        'status',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => OrderStatus::class,
        ];
    }
}
```

## 4. Factory

```bash
php artisan make:factory 'Order/OrderFactory' --model='App\Domains\Order\Models\Order' --no-interaction
```

Tambahkan atribut `UseModel` (stub bawaan tidak menyertakannya, dan tanpa itu factory menebak model `App\Order\Order`):

```php
<?php

namespace Database\Factories\Order;

use App\Domains\Order\Models\Order;
use Illuminate\Database\Eloquent\Factories\Attributes\UseModel;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Order>
 */
#[UseModel(Order::class)]
class OrderFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            //
        ];
    }
}
```

## 5. Migration

```bash
php artisan make:migration create_orders_table --no-interaction
```

Tetap di `database/migrations/`. Foreign key ke tabel domain lain boleh (`foreignId('customer_id')->constrained()`).

## 6. Action

```bash
php artisan make:class 'App\Domains\Order\Actions\CreateOrder' --no-interaction
```

```php
<?php

namespace App\Domains\Order\Actions;

use App\Domains\Order\Data\CreateOrderData;
use App\Domains\Order\Events\OrderCreated;
use App\Domains\Order\Models\Order;
use Illuminate\Support\Facades\DB;

class CreateOrder
{
    public function handle(CreateOrderData $data): Order
    {
        return DB::transaction(function () use ($data): Order {
            $order = Order::create([...]);

            OrderCreated::dispatch($order);

            return $order;
        });
    }
}
```

DTO di `Data/` opsional — pakai kalau input lebih dari beberapa field atau dipanggil dari lebih dari satu tempat. Untuk input sederhana, parameter bertipe biasa sudah cukup.

## 7. HTTP layer

```bash
php artisan make:controller 'App\Domains\Order\Http\Controllers\OrderController' --resource --no-interaction
php artisan make:request 'App\Domains\Order\Http\Requests\StoreOrderRequest' --no-interaction
```

Pola controller (Blade):

```php
public function index(): View
{
    $orders = Order::query()->with('customer')->latest()->paginate(20);

    return view('order.index', ['orders' => $orders]);
}

public function store(StoreOrderRequest $request, CreateOrder $createOrder): RedirectResponse
{
    $order = $createOrder->handle(CreateOrderData::fromRequest($request));

    return redirect()
        ->route('orders.show', $order)
        ->with('success', 'Order berhasil dibuat.');
}
```

## 7b. Views

```bash
php artisan make:view order.index --no-interaction
php artisan make:view order.create --no-interaction
php artisan make:view order.show --no-interaction
```

File ada di `resources/views/order/`. Markup dan class mengikuti skill `daisyui-blade` (layout `<x-layouts.app>`, komponen `x-ui.*`).

## 8. Policy

```bash
php artisan make:policy 'App\Domains\Order\Policies\OrderPolicy' --model='App\Domains\Order\Models\Order' --no-interaction
```

Gate otomatis menemukan `App\Domains\Order\Policies\OrderPolicy` untuk `App\Domains\Order\Models\Order` (mengganti `\Models\` → `\Policies\`), jadi tidak perlu registrasi manual.

## 9. Test

```bash
php artisan make:test --pest 'Order/CreateOrderTest' --no-interaction
php artisan test --compact tests/Feature/Order
```

## 10. Selesai

- `vendor/bin/pint --dirty --format agent`
- `php artisan route:list --path=orders` untuk memastikan route ter-load.
