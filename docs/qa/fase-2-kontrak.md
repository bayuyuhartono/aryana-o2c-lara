# Kontrak Fase 2 — Master Data

Ditetapkan oleh Narto (PM sekaligus lead architect), 2026-12-09. Acuan: PRD §5.1, keputusan #7 dan #11 di `docs/prd-review.md`.

## Prinsip umum

- **Uang** disimpan sebagai rupiah utuh, tipe `unsignedBigInteger`. Semua perhitungan memakai `App\Domains\Shared\Support\Rupiah`.
- **Takaran BOM dan stok** memakai `decimal(14,4)` dan diperlakukan sebagai string atau BigDecimal, tidak pernah sebagai float.
- **Kode** (`code`) unik per tabel dan diisi manual oleh user. Disimpan dalam huruf besar, misalnya `MAT-001` atau `TRL-STD-01`.
- Setiap master punya kolom **`is_active`**. Master yang nonaktif tidak muncul di pilihan dokumen baru, tetapi tetap tampil di dokumen lama.
- **Hapus** berupa hard delete dan hanya bisa dilakukan kalau datanya belum dipakai. Foreign key dari tabel dokumen di fase berikutnya wajib memakai `restrictOnDelete()`. Action hapus menangkap pelanggaran constraint itu dan melempar `App\Domains\Shared\Exceptions\RecordInUse` dengan pesan "Data masih dipakai di dokumen lain, nonaktifkan saja." Di Fase 2, product yang masih punya BOM tetap boleh dihapus (BOM ikut terhapus lewat cascade). Material yang masih dipakai di BOM produk tidak boleh dihapus.
- Semua perubahan master tercatat di log `audit` (trait `LogsAuditTrail` dari Shared).
- Permission yang dipakai: `customer.*`, `material.*`, `product.*`. BOM produk diubah lewat `product.update`.

## Customer (`app/Domains/Customer`)

Tabel `customers`:

| Kolom | Tipe | Keterangan |
|---|---|---|
| `id` | | |
| `code` | | unik |
| `company_name` | | |
| `npwp` | nullable | 15 atau 16 digit; disimpan hanya digitnya; ditampilkan dengan format |
| `pic_name` | | |
| `pic_phone` | nullable | |
| `pic_email` | nullable | |
| `shipping_address` | text | |
| `billing_address` | text | |
| `is_active` | | |
| timestamps | | |

Form punya opsi "Alamat tagih sama dengan alamat kirim" yang hanya berlaku di UI. Nilainya tetap disimpan di dua kolom.

## Material (`app/Domains/Material`)

Tabel `materials`:

| Kolom | Tipe | Keterangan |
|---|---|---|
| `id` | | |
| `code` | | unik |
| `name` | | |
| `unit` | string | Pilihan dari enum `MaterialUnit`: `kg`, `batang`, `pcs`, `meter`, `lembar`, `liter`, `set`, `roll`. Enum boleh ditambah nanti. |
| `stock` | decimal(14,4), nullable | Hanya informasi, tanpa mutasi otomatis (keputusan #11). |
| `latest_price` | unsignedBigInteger | |
| `is_active` | | |
| timestamps | | |

Tabel `material_price_histories`:

| Kolom | Tipe | Keterangan |
|---|---|---|
| `id` | | |
| `material_id` | FK, cascade | |
| `old_price` | nullable | null untuk harga awal |
| `new_price` | | |
| `source` | enum `PriceChangeSource` | `Initial`, `Manual`, `PurchaseOrder` |
| `source_type`, `source_id` | nullable morph | Diisi PO di Fase 4. |
| `changed_by` | FK users, nullable | |
| `changed_at` | | Index `(material_id, changed_at)`. |

Action yang dipakai bersama, termasuk oleh Fase 4:

```php
App\Domains\Material\Actions\UpdateMaterialPrice::handle(
    Material $material,
    int|string $newPrice,
    PriceChangeSource $source,
    ?Model $reference = null,
    ?User $actor = null,
): Material
```

Aturannya:
- Kalau harga tidak berubah, tidak ada yang dilakukan.
- Mengubah `latest_price` dan menulis satu baris history, dalam satu transaksi.
- Pembuatan material menulis history dengan sumber `Initial`.
- Form edit material **tidak** mengubah harga secara langsung. Perubahan harga selalu lewat action ini (sumber `Manual`).

## Product (`app/Domains/Product`)

Tabel `products`:

| Kolom | Tipe | Keterangan |
|---|---|---|
| `id` | | |
| `code` | | unik |
| `name` | | Nama atau tipe trolley. |
| `specification` | text, nullable | |
| `standard_price` | unsignedBigInteger | |
| `is_active` | | |
| timestamps | | |

Tabel `product_bom_items` (template BOM):

| Kolom | Tipe | Keterangan |
|---|---|---|
| `id` | | |
| `product_id` | FK, cascade | |
| `material_id` | FK, restrict | |
| `quantity` | decimal(14,4), > 0 | Takaran per 1 unit produk. |
| `notes` | nullable | |
| timestamps | | |

Kombinasi `(product_id, material_id)` unik.

Action yang dipakai bersama, termasuk oleh Fase 4 saat sinkronisasi dari PO:

```php
App\Domains\Product\Actions\SyncProductBom::handle(
    Product $product,
    array $items, // list<array{material_id:int, quantity:string, notes?:?string}>
    ?User $actor = null,
): Product
```

Aturannya:
- Template BOM diganti seluruhnya sesuai `$items`.
- Dicatat di audit dengan isi BOM lama dan baru.
- Material dalam satu BOM tidak boleh duplikat.
- Material nonaktif tidak boleh **ditambahkan** ke BOM. Baris yang sudah ada di BOM dan materialnya baru dinonaktifkan belakangan tetap boleh dipertahankan, termasuk kalau takarannya diubah. Halaman detail dan form produk menampilkan peringatan "BOM berisi material nonaktif".

Untuk membaca BOM beserta harga material terkini (dipakai Fase 4), sediakan query:

```php
Product::bomWithLatestPrices(): Collection
// item: material_id, code, name, unit, quantity, latest_price
```

Product boleh dibuat tanpa BOM, tetapi halaman detailnya menampilkan peringatan "BOM belum diisi".

## Komunikasi antar domain

- Product boleh membaca model `Material` (read-only, untuk relasi BOM). Product tidak boleh mengubah material.
- Perubahan harga material dari domain lain wajib lewat `UpdateMaterialPrice`.

## Seeder

`MasterDataDemoSeeder` berisi 3 klien, 10 material, dan 2 produk lengkap dengan BOM. Seeder ini **tidak** dipanggil dari `DatabaseSeeder`; jalankan manual untuk development (`php artisan db:seed --class=...`).

## UI (keputusan PM, 2026-12-09)

Pembagian dan kepemilikan file:

| Domain | Developer | File UI | File terjemahan |
|---|---|---|---|
| Customer | Handoko | `Http`, `Policies`, `routes.php`, `resources/views/customer/**` | `app/Domains/Customer/lang/id.json` |
| Product | Handoko | `Http`, `Policies`, `routes.php`, `resources/views/product/**` | `app/Domains/Product/lang/id.json` |
| Material | Sunyotok | `Http`, `Policies`, `routes.php`, `resources/views/material/**` | `app/Domains/Material/lang/id.json` |

- Sidebar milik Handoko. Ia menambahkan menu Master Data (Klien, Material, Produk), masing-masing dengan `@can('{modul}.read')`.
- Pola halaman:
  - **Index:** pencarian kode/nama, filter aktif/nonaktif/semua, pagination 15.
  - **Create/edit:** pakai komponen `ui.field`.
  - **Show:** halaman detail.
  - **Hapus:** lewat `ui.confirm-modal`. `RecordInUse` ditampilkan sebagai flash error.
  - **Aktif/nonaktif:** lewat `confirm-modal`, dengan permission `{modul}.update`.
  - **Tombol:** semua tombol mengikuti `@can`.
- Form request ada di `Http/Requests` dan memakai `authorize()` + `rules()`. Action tetap memvalidasi aturan domain.
- Route name: `customers.*`, `materials.*`, `products.*`. Policy didaftarkan di provider domain masing-masing.

**Customer**
- Checkbox "Alamat tagih sama dengan alamat kirim" (hanya di UI).
- NPWP diinput apa adanya dan disimpan sebagai digit saja. Halaman detail menampilkan `formatted_npwp`.

**Material**
- Form create punya harga awal. Form edit **tidak** punya field harga.
- Harga diubah lewat form "Ubah harga" di halaman detail, yang memanggil `UpdateMaterialPrice` dengan sumber `Manual`. Butuh `material.update`.
- Halaman detail menampilkan riwayat harga (terbaru di atas, dipaginasi): tanggal, harga lama → harga baru, sumber, dan user.

**Product**
- Editor BOM ada di halaman create/edit:
  - baris dinamis berisi material (hanya yang aktif), takaran, dan catatan;
  - tombol tambah/hapus baris memakai vanilla JS kecil di Blade, tanpa dependensi JS baru;
  - menyimpan lewat `SyncProductBom`.
- Halaman detail:
  - menampilkan BOM lewat `bomWithLatestPrices()`, berisi harga satuan terkini, subtotal per baris (takaran × harga, dibulatkan dengan `Rupiah`), dan **estimasi HPP per unit**;
  - menampilkan peringatan "BOM belum diisi" kalau BOM kosong.
