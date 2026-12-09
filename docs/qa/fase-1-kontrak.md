# Kontrak Fase 1 — RBAC

Ditetapkan oleh Narto (PM), 2026-12-09. Berlaku untuk developer dan QA.

## Nama permission

Format: `{modul}.{aksi}`.

**Modul:** `user`, `role`, `customer`, `material`, `product`, `quotation`, `purchase_order`, `delivery`, `invoice`, `payment`, `report`, `dashboard`, `setting`.

**Aksi:** `create`, `read`, `update`, `delete`, `approve`, `print`. Matrix-nya penuh: semua modul × semua aksi dibuat, meskipun ada kombinasi yang tidak dipakai.

**Permission khusus:** `material.sync_master`, untuk sinkronisasi BOM/harga dari PO ke master data (keputusan #7).

`approve` juga dipakai sebagai hak **void** di modul itu (keputusan #9 dan #10).

## Role default

Slug role, dengan nama tampilan dalam kurung:

| Role | Hak |
|---|---|
| `super-admin` (Super Admin / IT) | Semua hak, lewat `Gate::before`. |
| `sales` (Sales / Admin Penjualan) | quotation: semua aksi. purchase_order: create, read, update, delete, approve, print (delete ditambahkan di Fase 4 supaya Sales bisa menghapus draft PO). customer: create, read, update. product: read. delivery, invoice, payment: read. dashboard: read. report: read. |
| `ppic` (Produksi / PPIC & Gudang) | product dan material: create, read, update, delete. `material.sync_master`. purchase_order: read, update. delivery: semua aksi. customer, quotation: read. dashboard: read. report: read. |
| `finance` (Finance / Accounting) | invoice dan payment: semua aksi. delivery, purchase_order, customer, quotation, product, material: read. setting: read, update. dashboard: read. report: read, print (ditambahkan di Fase 10 untuk export rekap pajak dan piutang). |
| `management` (Manajemen / Direktur) | `read` di semua modul, plus report: print. |

Hak role bisa diubah lewat UI. Tabel ini hanya nilai awal dari seeder.

## Override per user

Tiap user punya override per permission dengan tiga nilai: **ikut role** (tidak ada override), **izinkan** (grant), dan **tolak** (revoke).

Urutan resolusi:
1. User nonaktif tidak punya hak apa pun.
2. Super Admin selalu diizinkan.
3. Override tolak.
4. Override izinkan.
5. Hak dari role.

Pengecekan memakai API standar Laravel (`$user->can('customer.create')`, `@can`, policy, middleware `can:`), dan wajib menghormati override.

## User

- Ada kolom `is_active`. User nonaktif ditolak saat login, dan sesi yang sedang berjalan ikut ditolak.
- User tidak bisa menonaktifkan dirinya sendiri.
- Super Admin terakhir yang aktif tidak bisa dinonaktifkan atau dicabut role-nya.

## Audit log

Perubahan berikut dicatat di log `audit` (old/new value): permission role, override user, role user, dan status aktif user.

## Nama class dan API (keputusan PM, mengikat)

**Model dan User**
- Model role memakai `App\Domains\Access\Models\Role extends Spatie\Permission\Models\Role` dengan kolom `display_name`, dan didaftarkan di `config/permission.php` → `models.role`. UI menampilkan `$role->display_name`. Satu user punya satu role (`syncRoles([$role])`).
- `app/Models/User.php` diubah oleh **sunyotok**:
  - trait `HasRoles`;
  - cast `is_active` ke `bool`;
  - scope `active()`;
  - relasi `permissionOverrides(): HasMany`.

**Enum** di `App\Domains\Access\Enums`, masing-masing dengan `label(): string` berbahasa Indonesia:

| Enum | Case |
|---|---|
| `PermissionModule` | `User='user'`, `Role='role'`, `Customer='customer'`, `Material='material'`, `Product='product'`, `Quotation='quotation'`, `PurchaseOrder='purchase_order'`, `Delivery='delivery'`, `Invoice='invoice'`, `Payment='payment'`, `Report='report'`, `Dashboard='dashboard'`, `Setting='setting'` |
| `PermissionAction` | `Create`, `Read`, `Update`, `Delete`, `Approve`, `Print` (value lowercase) |
| `OverrideEffect` | `Grant='grant'`, `Revoke='revoke'` |

**`App\Domains\Access\Support\PermissionRegistry`** (static):
- `name(PermissionModule, PermissionAction): string` mengembalikan nama permission, misalnya `'customer.create'`.
- `all(): list<string>` mengembalikan semua nama permission, termasuk `material.sync_master`.
- `matrix(): array<string, array<string, string>>` dengan bentuk `[modul => [aksi => nama permission]]`.
- `special(): array<string, string>` dengan bentuk `['material.sync_master' => label]`.
- `label(string $permission): string`.

**`App\Domains\Access\Models\UserPermissionOverride`**
- Kolom `user_id`, `permission_id`, dan `effect` (cast ke `OverrideEffect`).
- Relasi `user()` dan `permission()`.

**`App\Domains\Access\Support\PermissionResolver`**
- `allows(User, string $permission): bool`. Ini yang dipakai `Gate::before`.
- `source(User, string $permission): string`, mengembalikan salah satu dari `inactive`, `super_admin`, `revoke`, `grant`, `role`, atau `none`. Halaman override memakai ini untuk menampilkan asal hak efektif.

**Exception: `App\Domains\Access\Exceptions\AccessRuleViolation extends \DomainException`**
- Dibuat lewat static constructor `cannotDeactivateSelf()` dan `lastActiveSuperAdmin()`.
- Pesannya dalam Bahasa Indonesia dan aman ditampilkan sebagai flash error.

**Sesi user nonaktif**
- `SetUserActive` **tidak** memutus sesi.
- Sesi diputus oleh middleware `App\Domains\Access\Http\Middleware\EnsureUserIsActive` (milik handoko), yang didaftarkan di grup `web` lewat `bootstrap/app.php`. Handoko boleh mengubah `bootstrap/app.php` untuk ini.

**Gate dan override**
- Override disimpan di tabel `user_permission_overrides`, bukan di `model_has_permissions` milik spatie.
- Pengecekan permission bawaan spatie dimatikan (`register_permission_check_method=false`) dan diganti satu `Gate::before` milik kita.
- `Gate::before` hanya memutuskan ability yang terdaftar di `PermissionRegistry::all()`, dengan mengembalikan `true` atau `false`. Untuk ability lain (method policy) dia mengembalikan `null`, kecuali Super Admin yang aktif selalu mendapat `true`.

## Pencegahan eskalasi hak (keputusan PM)

- Hanya Super Admin yang boleh:
  - memberi role `super-admin`;
  - mengedit user ber-role `super-admin`;
  - mengubah override atau status aktif user ber-role `super-admin`.
- User non-Super-Admin tidak boleh mengubah role atau override dirinya sendiri. Nama, email, dan password dirinya sendiri tetap boleh diubah kalau ia punya `user.update`.
- Toggle aktif/nonaktif memakai `user.update`. Tidak ada hard delete user, jadi `user.delete` belum dipakai.
- Pemegang `role.read` saja melihat halaman role dalam mode read-only. Matrix role `super-admin` selalu read-only, dengan keterangan "selalu punya semua hak".
- Dashboard cukup memakai middleware `auth` sampai Fase 9. Di Fase 9 ditentukan halaman tujuan bagi user yang tidak punya `dashboard.read`.

## Aturan "tidak bisa memberi hak yang tidak dimiliki" (keputusan PM dari review, berlaku untuk non-Super-Admin)

- **Matrix role:** user tidak boleh mengubah matrix role yang sedang ia pegang sendiri. Di role lain, ia hanya boleh **menambahkan** permission yang ia sendiri punya secara efektif. Mencabut permission selalu boleh.
- **Override user:** user hanya boleh memberi override **izinkan** untuk permission yang ia sendiri punya secara efektif. Override **tolak** dan **ikut role** selalu boleh.
- **Penugasan role:** user hanya boleh memberikan role yang seluruh permission-nya ia punya secara efektif.
- Pelanggaran ditolak dengan error validasi per permission atau role yang menyebutkan nama permission/role tersebut. Di UI, pilihan yang tidak boleh ditampilkan dalam keadaan disabled.
