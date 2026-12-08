---
name: domain-modular
description: Konvensi struktur folder domain modular (app/Domains/{Domain}) untuk project Laravel O2C ini (web app Blade) — di mana file ditaruh, cara scaffold domain baru (model, action, controller, request, view Blade, provider, route, factory, migration, test), aturan komunikasi antar domain, dan audit pelanggaran struktur. Pakai skill ini setiap kali menambah atau mengubah kode PHP di app/ (model, controller, action, enum, event, job, policy, request, resource), saat diminta "bikin domain/modul baru", "tambah fitur order/invoice/payment/customer", "taruh file ini di mana", atau "cek/audit struktur domain" — bahkan kalau user tidak menyebut kata "domain".
---

# Domain Modular (app/Domains)

Project ini (Order-to-Cash) mengelompokkan kode per **domain bisnis**, bukan per jenis file. Tujuannya: semua yang menyangkut "Order" bisa ditemukan di satu folder, dan batas antar domain terlihat jelas. Kalau ragu sebuah file milik domain mana, tanya: "aturan bisnis siapa yang berubah kalau file ini berubah?"

Yang **tetap di lokasi default Laravel** (supaya artisan, Pest, dan tooling langsung jalan):
- Migration → `database/migrations/` (flat, seperti biasa)
- Factory → `database/factories/{Domain}/{Model}Factory.php`
- Seeder → `database/seeders/`
- Test → `tests/Feature/{Domain}/` dan `tests/Unit/{Domain}/`
- View Blade → `resources/views/{domain}/` (kebab-case, mis. `resources/views/credit-note/index.blade.php`), dipanggil `view('order.index')`. Komponen UI bersama di `resources/views/components/`. Styling pakai daisyUI — lihat skill `daisyui-blade`.
- `App\Models\User` tetap di `app/Models` (dipakai config auth). Domain lain boleh relasi ke `User`.

## Struktur satu domain

```
app/Domains/
├── Order/
│   ├── Actions/            # logika bisnis, satu class = satu use case
│   ├── Data/               # DTO readonly (input/output Action)
│   ├── Enums/
│   ├── Events/
│   ├── Listeners/
│   ├── Exceptions/
│   ├── Http/
│   │   ├── Controllers/
│   │   ├── Requests/
│   │   └── Resources/      # opsional, hanya kalau ada endpoint JSON
│   ├── Jobs/
│   ├── Models/
│   ├── Policies/           # auto-discovered oleh Gate (Models → Policies)
│   ├── routes.php
│   └── OrderServiceProvider.php
├── Customer/
├── Invoice/
├── Payment/
└── Shared/                 # hal lintas domain yang benar-benar generik (Money, trait, base class)
```

Buat subfolder **hanya saat dibutuhkan** — domain tanpa event tidak perlu folder `Events/` kosong.

Namespace mengikuti path: `App\Domains\Order\Actions\CreateOrder`.

Nama domain: tunggal, PascalCase, bahasa Inggris (`Order`, `Invoice`, `CreditNote`), sejajar dengan istilah bisnis O2C.

## Aturan inti (dan alasannya)

1. **Controller tipis, logika di Action.** Controller cuma: authorize → validasi (Form Request) → panggil Action → `return view(...)` atau `redirect()->route(...)->with('success', ...)`. Alasannya: Action bisa dipanggil dari controller, job, command, atau domain lain tanpa duplikasi, dan mudah dites.
   - Action pakai method `handle()`, di-inject lewat container.
   - Nama Action: kata kerja + objek (`CreateOrder`, `ConfirmOrder`, `IssueInvoice`, `RecordPayment`).
2. **Domain boleh memakai Model dan Action domain lain, tapi tidak boleh menyentuh `Http/` domain lain.** Controller/Request/Resource itu milik domain-nya sendiri.
3. **Efek samping lintas domain lewat Event.** Contoh: `Order` tidak memanggil `IssueInvoice` langsung saat order dikonfirmasi; `Order` dispatch `OrderConfirmed`, lalu listener di `Invoice/Listeners/` yang membuat invoice. Ini menjaga arah dependensi tetap satu arah dan alur O2C bisa dilacak dari event.
4. **`Shared/` bukan tempat sampah.** Masuk `Shared` hanya kalau dipakai ≥2 domain dan tidak punya aturan bisnis domain tertentu. Kalau cuma dipakai satu domain, taruh di domain itu.
5. **Jangan buat file baru di `app/Models`, `app/Http/Controllers`, `app/Actions`, dll.** Semua kode baru masuk ke domain. (`app/Http/Controllers/Controller.php` base class dan `app/Providers/AppServiceProvider.php` tetap boleh ada.)
6. **Route didefinisikan di `routes.php` domain**, di-load oleh service provider domain dengan middleware `web`. Jangan tambahkan route domain ke `routes/web.php`.
7. **View tidak berisi logika bisnis.** Hitungan (total, status boleh-diapakan) disiapkan di Model/Action, view hanya menampilkan. Query jangan dipanggil dari Blade — eager load di controller supaya tidak N+1.

## Panduan saat coding (menaruh file)

| Mau bikin | Lokasi |
|---|---|
| Model `Order` | `app/Domains/Order/Models/Order.php` |
| Status order | `app/Domains/Order/Enums/OrderStatus.php` |
| Logika konfirmasi order | `app/Domains/Order/Actions/ConfirmOrder.php` |
| Halaman / aksi | `app/Domains/Order/Http/Controllers/OrderController.php` + entri di `app/Domains/Order/routes.php` |
| Tampilan daftar order | `resources/views/order/index.blade.php` |
| Validasi input | `app/Domains/Order/Http/Requests/StoreOrderRequest.php` |
| Otorisasi | `app/Domains/Order/Policies/OrderPolicy.php` |
| Reaksi Invoice saat order dikonfirmasi | `app/Domains/Invoice/Listeners/CreateInvoiceForConfirmedOrder.php` |
| Factory | `database/factories/Order/OrderFactory.php` |
| Test fitur | `tests/Feature/Order/ConfirmOrderTest.php` |

Kalau domain-nya belum ada, scaffold dulu (lihat bawah) — jangan menaruh file "sementara" di `app/Models`.

## Scaffold domain baru

Ikuti langkah lengkap dan template di [references/scaffold.md](references/scaffold.md). Ringkasnya:

1. `php artisan make:provider 'App\Domains\{Domain}\{Domain}ServiceProvider' --no-interaction` (otomatis terdaftar di `bootstrap/providers.php`), lalu isi `boot()` untuk load `routes.php`.
2. Buat `routes.php` domain.
3. Generate class dengan **namespace lengkap berawalan `App\`** — tanpa awalan itu artisan menaruhnya di namespace default (mis. `App\Models\Domains\...`):
   ```bash
   php artisan make:model 'App\Domains\Order\Models\Order' --no-interaction
   php artisan make:controller 'App\Domains\Order\Http\Controllers\OrderController' --resource --no-interaction
   php artisan make:request 'App\Domains\Order\Http\Requests\StoreOrderRequest' --no-interaction
   php artisan make:class 'App\Domains\Order\Actions\CreateOrder' --no-interaction
   php artisan make:enum 'App\Domains\Order\Enums\OrderStatus' --string --no-interaction
   php artisan make:policy 'App\Domains\Order\Policies\OrderPolicy' --model='App\Domains\Order\Models\Order' --no-interaction
   php artisan make:migration create_orders_table --no-interaction
   php artisan make:factory 'Order/OrderFactory' --model='App\Domains\Order\Models\Order' --no-interaction
   php artisan make:test --pest 'Order/CreateOrderTest' --no-interaction
   php artisan make:view order.index --no-interaction   # juga create, edit, show sesuai kebutuhan
   ```
   Jangan pakai `make:model -mfc` dsb. — flag itu menaruh factory/controller di path yang salah.
4. **Hubungkan model ↔ factory secara eksplisit**, karena resolver default Laravel tidak bisa menebak path domain:
   - Model: `#[UseFactory(OrderFactory::class)]` (`Illuminate\Database\Eloquent\Attributes\UseFactory`) + `use HasFactory;`
   - Factory: `#[UseModel(Order::class)]` (`Illuminate\Database\Eloquent\Factories\Attributes\UseModel`)
5. Jalankan test domain dan `vendor/bin/pint --dirty --format agent`.

## Audit struktur

Saat diminta mengecek/merapikan struktur, ikuti checklist di [references/audit.md](references/audit.md). Laporkan temuan per kategori dengan path file, dan usulkan perpindahan file — jangan memindahkan file tanpa persetujuan user, karena perpindahan namespace berdampak ke banyak import.

## Skill lain yang relevan

Skill ini hanya mengatur **di mana** dan **batas domain**. Untuk tampilan Blade + daisyUI ikuti `daisyui-blade`; untuk cara menulis kodenya (Eloquent, validasi, query, test) ikuti `laravel-best-practices` dan `testing-best-practices`.
