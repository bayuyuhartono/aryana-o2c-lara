Verdict: FAIL

# Hasil QA Fase 1 — Access (RBAC)

Tanggal: 2026-12-09. Pemeriksa: Wardoyo (t11), penugasan Narto (t12).

**Temuan: 0 blocker / 0 major / 1 minor.** Penjaga anti-eskalasi yang diperiksa bekerja, tetapi payload override dengan tipe data yang dimanipulasi memicu HTTP 500 sebelum validasi selesai.

Acuan: `docs/qa/fase-1.md`, seluruh `docs/qa/fase-1-kontrak.md` termasuk tambahan anti-eskalasi, PRD §2/§6, keputusan #7/#9/#10, Fase 1 di plan, `docs/team.md`, serta skill domain-modular, laravel-best-practices, testing-best-practices dan daisyui-blade. Aturan terbaru PM tentang warna tema tanpa test otomatis dipatuhi; temuan warna audit lama tidak dibuka kembali. Bahasa komentar/PHPDoc tidak dinilai.

## Tabel temuan

| # | Severity (blocker/major/minor) | File:line | Temuan | Cara reproduksi |
|---|---|---|---|---|
| 1 | minor | `app/Domains/Access/Http/Requests/UpdateUserPermissionOverridesRequest.php:113` (dipanggil dari baris 39) | Nilai override bertipe array memicu `Array to string conversion` dan HTTP 500. Closure validasi `overrides` memanggil `flattenedChoices()` yang melakukan cast string sebelum rule anak `string` menolak tipe tersebut. Seharusnya menjadi error validasi, tanpa exception server. Tidak ditemukan perubahan override atau eskalasi hak dari request ini. Suite memiliki kasus pilihan invalid, tetapi belum mencakup tipe array pada nilai effect. | Login sebagai user management dengan override grant `user.update`, target user sales yang berbeda. Kirim `PUT /users/{target}/permissions` dengan `Accept: application/json` dan body `{"overrides":{"invoice":{"create":["grant"]}}}`. Aktual 500, message `Array to string conversion` saat debug aktif; harapan 422 dengan error field. Reproduksi lewat Laravel HTTP testing kernel pada SQLite `:memory:`. Usulan: validasi bentuk/nilai sebelum flatten/cast dan tambah test regresi payload ini. |

## Perintah wajib

Database lokal aplikasi tidak dipakai. Migration dan rerun seed menggunakan SQLite sementara `/private/tmp/aryana-qa-fase-1.sqlite`; suite memakai `:memory:` sesuai konfigurasi test.

| Perintah | Exit code | Output ringkas |
|---|---|---|
| `DB_CONNECTION=sqlite DB_DATABASE=/private/tmp/aryana-qa-fase-1.sqlite DB_URL= php artisan migrate:fresh --seed --no-interaction` | 0 | 15 migration DONE; PermissionSeeder, RoleSeeder, TaxRateSeeder, SuperAdminSeeder DONE. Lima migration master data Fase 2 ikut dijalankan oleh perintah global, tanpa dinilai sebagai cakupan Fase 1. |
| `DB_CONNECTION=sqlite DB_DATABASE=/private/tmp/aryana-qa-fase-1.sqlite DB_URL= php artisan db:seed --no-interaction` | 0 | Seluruh seeder selesai lagi tanpa unique/duplicate error. RoleSeeder memanggil PermissionSeeder kembali; tetap berhasil. |
| `php artisan test --compact` | 0 | `{"tool":"pest","result":"passed","tests":243,"passed":243,"assertions":1241,"duration_ms":19045}`. Ini jumlah suite global saat dijalankan, termasuk test Fase 2 yang tidak di-review dalam tugas ini. |
| `vendor/bin/pint --test` | 0 | `{"tool":"pint","result":"passed"}` |
| `npm run build` | 0 | Vite 8.4.2, daisyUI 5.8.3; 3 modules transformed; built in 345ms; CSS 139.55 kB / gzip 22.46 kB. Ada pemberitahuan optional fontaine untuk optimized font fallbacks; build berhasil, tidak memasang paket tambahan. |
| `php artisan route:list --except-vendor` | 0 | 17 route saat pengambilan output: root/dashboard, login GET/POST, logout POST, users index/create/store/edit/update/activate/deactivate/permissions GET/PUT, roles index/permissions GET/PUT. Tidak ada route DELETE user. |

Versi dikonfirmasi dengan `composer show --direct`: Laravel 13.45.0, permission 8.6.0, activitylog 5.1.7, Pest 5.4.0, plugin Laravel Pest 5.0.1. Package JS dibaca dari package.json.

## Percobaan request manipulasi tambahan

Di luar suite repo, QA menjalankan harness sementara `/private/tmp/aryana-qa-fase-1-requests.php` memakai Laravel HTTP testing kernel dan factory pada database in-memory. Harness tidak menjadi kode/test repo dan tidak menyentuh data lokal. Actor adalah user management dengan grant `user.create`, `user.update`, `role.update`; target adalah user sales lain.

Perintah reproduksi harness:

```sh
APP_ENV=testing APP_DEBUG=true DB_CONNECTION=sqlite DB_DATABASE=:memory: DB_URL= CACHE_STORE=array SESSION_DRIVER=array php /private/tmp/aryana-qa-fase-1-requests.php
```

Harness final exit 0; status setiap respons dicetak untuk diperiksa QA. Exit harness bukan klaim bahwa semua respons sesuai harapan: kasus terakhir sengaja mengungkap 500.

| Payload/jalur | Aktual | Hasil |
|---|---|---|
| POST user baru dengan role super-admin | 422, error `role_id` menyebut Super Admin / IT | Ditolak |
| PUT user lain menjadi super-admin | 422, error `role_id` | Ditolak |
| PUT profil Super Admin | 403 | Ditolak |
| PATCH aktifkan/nonaktifkan Super Admin | 403 untuk keduanya | Ditolak |
| PUT override Super Admin | 403 | Ditolak |
| PUT role diri sendiri | 403 | Ditolak |
| PUT override diri sendiri | 403 | Ditolak |
| PUT matrix role management yang dipegang actor | 403 | Ditolak |
| PUT matrix sales menambah `invoice.create` yang tidak dimiliki actor | 422, error `permissions.0` menyebut permission | Ditolak |
| PUT override grant `invoice.create` yang tidak dimiliki actor | 422, error `overrides.invoice.create` menyebut permission | Ditolak |
| PUT user lain diberi role finance / POST user baru role finance | 422 untuk keduanya, error `role_id` menyebut role | Ditolak |
| PUT profil dengan tambahan `is_active=false`, `roles=['super-admin']`, `permission_overrides` | 302, hanya perubahan profil yang diizinkan diterima | Field sensitif diabaikan; target tetap aktif, role sales, tanpa override |
| PUT nilai effect `['grant']` | 500 | Temuan #1 |

State akhir: `target_role=["sales"]`, `target_active=true`, `target_overrides=0`, `created_attack_account=false`, `manager_role=["management"]`. Dengan demikian tidak ada role/hak ilegal yang tersimpan pada percobaan tersebut.

Percobaan no-op pada AssignUserRole, SetUserActive, SyncRolePermissions, dan SetUserPermissionOverride tidak menambah activity: `no_op_audit_before=3`, `no_op_audit_after=3`.

Percobaan awal harness sempat berhenti karena pembaca hasil QA mencoba decode respons redirect HTML sebagai JSON; pembaca harness diperbaiki di `/private/tmp`, lalu seluruh kasus dijalankan ulang. Ini bukan kegagalan aplikasi atau perubahan kode repo.

## Checklist dan bukti

| Area | Hasil | Bukti |
|---|---|---|
| 79 permission | PASS | PermissionRegistryTest menguji 13×6+1, nama dan duplikasi; seed memakai seluruh registry. |
| Lima default role sesuai kontrak | PASS | RolePermissionTest membandingkan seluruh 79 permission untuk tiap role dengan dataset harapan independen; inspeksi RoleSeeder sesuai tabel. |
| Resolusi nonaktif → Super Admin → revoke → grant → role | PASS | RolePermissionTest dan EffectivePermissionsTest mencakup grant/revoke/inherit, Super Admin, nonaktif, sumber dan reload user. |
| Ability policy tetap ke policy | PASS | Gate memutus permission registry; ability lain null, kecuali aktif Super Admin/nonaktif sesuai kontrak. Test custom ability dan request policy lulus. Spatie check bawaan dimatikan. |
| Tiga pilihan override, sumber efektif, efek akses | PASS untuk payload valid | UserPermissionOverridePageTest menguji penyimpanan grant/revoke/inherit, source badge, membuka/menutup akses halaman dan invalid choice. Payload tipe array gagal sesuai temuan #1. |
| CRUD user tanpa hard delete | PASS | Create/update/index/search/pagination teruji; tidak ada DELETE route, request DELETE mendapat 405 dan record tetap ada. |
| Email unik, password edit opsional | PASS | Test create/update unique email; password hanya diubah bila diisi. |
| is_active bukan mass assignable | PASS | Fillable hanya name/email/password; percobaan field sensitif mempertahankan active status. |
| User nonaktif | PASS | Password benar memberi pesan nonaktif; password salah memberi pesan generik. Middleware web memutus autentikasi pada request berikutnya. Test InactiveUserTest lulus. |
| Super Admin aktif terakhir | PASS | Guard transaksi/row lock; test gagal demosi/deaktivasi ketika terakhir, berhasil demosi bila admin aktif lain ada; HTTP menampilkan flash error. |
| Tidak bisa menonaktifkan diri sendiri | PASS | Action guard dan HTTP test; non-admin juga ditolak manageAccess pada dirinya. |
| Non-admin tidak menyentuh akun Super Admin | PASS | Policy + Form Request; request GET/PUT/PATCH dan override ditolak, data tidak berubah. |
| Non-admin tidak mengubah role/override diri sendiri | PASS | Request manipulasi 403; edit nama/email/password tanpa role tetap diperbolehkan oleh test. |
| Non-admin tidak mengedit matrix role sendiri | PASS | UI read-only; PUT manipulasi 403. |
| Tidak memberi permission/override/role di luar hak efektif | PASS | Request manipulasi menghasilkan validasi bernama permission/role. Grant milik actor, revoke dan inherit teruji di suite; opsi UI terlarang disabled. Mempertahankan grant/role yang sudah ada tidak mengubah akses dan tidak dihitung sebagai grant baru. |
| Otorisasi route dan menu/tombol | PASS | Route auth + can/Form Request; akses ilegal policy mendapat 403, validasi hak penugasan mendapat 422/redirect error sesuai kontrak. Sidebar/menu/tombol punya test per role dan override. Dashboard auth-only dan user.delete tidak dipakai sesuai PM. |
| Audit old/new | PASS | AccessActionsTest mencakup permission role, override, role user, aktif/nonaktif dengan old/new; actor pada log diperiksa. Percobaan empat no-op tidak menambah log. |
| Idempotensi seed dan hak custom dipertahankan | PASS | Migration/seed dan rerun berhasil; RoleSeederTest memastikan lima role, permission tidak dobel, hak role yang diubah tetap dipertahankan, akun admin mendapat satu role super-admin. |
| UI daisyUI 5, komponen bersama, matrix read-only | PASS | Inspeksi Blade dan test role.read-only, role super-admin read-only, checkbox/select disabled, tabel/field/badge/modal dan pagination. Tidak melakukan browser visual/manual. |
| Bahasa identifier/test/exception | PASS dalam cakupan yang diperiksa | Source Access dan Fase 0 memakai identifier/nama test/source message Inggris; teks terjemahan dan harapan UI test Indonesia bukan pelanggaran. Bahasa komentar/PHPDoc dikecualikan. |
| UI terjemahan Indonesia dan lokasi lang | PASS | `.env` dan `.env.example` memakai APP_LOCALE=id; UI memakai __(), test memeriksa pesan Indonesia. Empat file lang/id tersedia; JSON Access/Shared/Reporting dimuat provider masing-masing. |
| Struktur domain | PASS | Access actions/models/policies/requests/controllers/middleware/provider/routes berada dalam domain; User pada pengecualian app/Models. Migration/seeder/factory/test/view memakai lokasi yang diizinkan. |
| Test perilaku | PASS dengan satu celah validasi | Suite mencakup aturan bisnis utama; input effect bertipe array belum menjadi regresi otomatis dan dibuktikan lewat request tambahan pada temuan #1. |

## Batas cakupan dan perubahan QA

File Customer/Material/Product, migration, view, dan test Fase 2 tidak dinilai. Perintah global dapat mengeksekusinya; tidak ada kegagalan Fase 2 dalam output suite yang dicatat. Tim sedang mengerjakan Fase 2 paralel, sehingga jumlah route/file sesudah pemeriksaan bisa berubah.

Tidak ditemukan `.ai/rules`. QA hanya menambahkan `docs/qa/fase-1-hasil.md` di repo; tidak mengubah kode/test, tidak menjalankan formatter penulis source, tidak menambah dependensi, dan tidak melakukan commit. Tidak ada keputusan produk/arsitektur baru yang diperlukan untuk memperbaiki tipe payload pada temuan ini.
