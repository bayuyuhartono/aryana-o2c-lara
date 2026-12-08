Verdict: PASS

# Hasil QA ulang Fase 1 — Access (RBAC)

Tanggal: 2026-12-09. Pemeriksa: Wardoyo (t11), penugasan Narto (t12).

**Temuan terbuka: 0 blocker / 0 major / 0 minor.** Temuan minor #1 pada `docs/qa/fase-1-hasil-1.md` ditutup. Tidak ditemukan regresi Fase 1 dalam pemeriksaan ini.

Acuan: `docs/qa/fase-1.md`, seluruh `docs/qa/fase-1-kontrak.md`, PRD §2/§6, keputusan mengikat `docs/prd-review.md`, Fase 1 `docs/plan.md`, aturan bahasa `docs/team.md`, dan skill domain-modular, laravel-best-practices, testing-best-practices serta daisyui-blade yang dipakai pada audit sebelumnya. Keputusan PM tentang dashboard auth-only, user.delete, struktur nested override, TaxRateSeeder dan warna tanpa test otomatis tetap dipatuhi. Bahasa komentar/PHPDoc tidak dinilai.

## Tabel temuan

| # | Severity (blocker/major/minor) | File:line | Temuan | Cara reproduksi |
|---|---|---|---|---|
| — | — | — | Tidak ada temuan terbuka dalam cakupan Fase 1. | — |

## Verifikasi perbaikan

| Perbaikan | Hasil | Bukti |
|---|---|---|
| Nilai override berupa array | PASS — temuan lama CLOSED | `flattenedChoices()` sekarang hanya memproses array modul/aksi dan nilai string. Payload lama `{"overrides":{"invoice":{"create":["grant"]}}}` mendapat 422 dengan error `overrides.invoice.create`, tanpa exception server dan tanpa perubahan hak. |
| Bentuk payload override lain | PASS | MalformedInputTest mencakup array, integer, modul string, overrides string dan campuran nilai valid/rusak. JSON ditolak 422; request form dapat redirect dan render ulang dengan 200; tidak ada override tersimpan. |
| Matrix role malformed | PASS | Test nested array, integer, dan string menggantikan list: JSON 422, form render ulang 200, permission role tidak berubah. |
| Text field dan render ulang | PASS dalam cakupan Access | Kasus login email/password, create user name/email/role_id, dan edit user email mendapat validasi dan halaman form tetap bisa dirender. Inspeksi ui.field menunjukkan array old input tidak lagi diteruskan sebagai value input. |
| Query `?search[]=x` pada users index | PASS | Kasus users.index pada MalformedInputTest mendapat 200; controller hanya memakai search bila nilainya string. |
| NPWP, BOM, dan halaman master data | Di luar cakupan | Kasus Customer/Product berada di file test yang sama dan ikut suite global, tetapi tidak dijadikan penilaian QA Fase 1. Pemeriksaan textarea bersama juga tidak dianggap sebagai persetujuan fitur Fase 2. |

## Perintah wajib dan output

Migration/seed memakai SQLite sementara `/private/tmp/aryana-qa-fase-1.sqlite`. Database lokal aplikasi tidak disentuh. Suite dan harness request memakai SQLite `:memory:`.

| Perintah | Exit code | Output ringkas |
|---|---|---|
| `DB_CONNECTION=sqlite DB_DATABASE=/private/tmp/aryana-qa-fase-1.sqlite DB_URL= php artisan migrate:fresh --seed --no-interaction` | 0 | Drop tabel DONE; 15 migration DONE; PermissionSeeder, RoleSeeder, TaxRateSeeder, SuperAdminSeeder DONE. Migration Fase 2 ikut perintah global, tanpa dinilai sebagai hasil QA fase tersebut. |
| `DB_CONNECTION=sqlite DB_DATABASE=/private/tmp/aryana-qa-fase-1.sqlite DB_URL= php artisan db:seed --no-interaction` | 0 | Semua seeder selesai ulang tanpa duplicate/unique error. |
| `php artisan test --compact` | 0 | `{"tool":"pest","result":"passed","tests":373,"passed":373,"assertions":1763,"duration_ms":37179}`. Jumlah suite global, termasuk test Fase 2; tidak ada kegagalan yang perlu dipisahkan. |
| `vendor/bin/pint --test` | 0 | `{"tool":"pint","result":"passed"}` |
| `npm run build` | 0 | Vite 8.4.2, daisyUI 5.8.3; 3 modules transformed; built in 375ms; CSS 140.33 kB / gzip 22.62 kB. Pemberitahuan optional fontaine untuk optimized font fallbacks tetap muncul dan tidak menggagalkan build. |
| `php artisan route:list --except-vendor` | 0 | 45 route global saat diperiksa, termasuk Customer/Material/Product. Route Access tetap login GET/POST, logout POST, users index/create/store/edit/update/activate/deactivate/permissions GET/PUT, roles index/permissions GET/PUT; tidak ada DELETE user. |

`composer show --direct` mengonfirmasi Laravel 13.45.0, permission 8.6.0, activitylog 5.1.7, Pest 5.4.0 dan plugin Laravel Pest 5.0.1. Tidak ada perubahan dependensi oleh QA.

## Request anti-eskalasi dan reproduksi lama

Harness sementara audit sebelumnya dijalankan kembali tanpa perubahan pada kode repo:

```sh
APP_ENV=testing APP_DEBUG=true DB_CONNECTION=sqlite DB_DATABASE=:memory: DB_URL= CACHE_STORE=array SESSION_DRIVER=array php /private/tmp/aryana-qa-fase-1-requests.php
```

Exit 0; seluruh 15 kasus menghasilkan status sesuai harapan. Actor management mendapat grant user.create/user.update/role.update untuk menguji penjaga tambahan di luar role default. Target adalah user sales lain.

| Percobaan manipulasi | Aktual | Hasil |
|---|---|---|
| POST user baru / PUT user lain dengan role super-admin | 422, error role_id menyebut role | PASS |
| PUT profil Super Admin | 403 | PASS |
| PATCH aktifkan dan nonaktifkan Super Admin | 403 masing-masing | PASS |
| PUT override Super Admin | 403 | PASS |
| PUT role diri sendiri | 403 | PASS |
| PUT override diri sendiri | 403 | PASS |
| PUT matrix role yang dipegang actor | 403 | PASS |
| Tambah permission matrix di luar hak actor | 422, error permissions.0 menyebut invoice.create | PASS |
| Grant override di luar hak actor | 422, error overrides.invoice.create | PASS |
| POST user baru / PUT user lain dengan role finance di luar hak actor | 422, error role_id menyebut Finance / Accounting | PASS |
| Injeksi is_active=false, roles super-admin dan permission_overrides lewat update profil | 302; field sensitif diabaikan | PASS |
| Payload lama array effect `["grant"]` | 422, error field berbahasa Indonesia | PASS |

Output state akhir:

```text
target_role=["sales"]
target_active=true
target_overrides=0
created_attack_account=false
manager_role=["management"]
no_op_audit_before=3
no_op_audit_after=3
```

Empat no-op terakhir meliputi penugasan role yang sama, active status yang sama, matrix permission yang sama dan inherit tanpa override. Tidak ada log tambahan.

## Checklist ulang

| Area checklist | Hasil | Bukti |
|---|---|---|
| 79 permission dan lima role default | PASS | PermissionRegistryTest dan RolePermissionTest menguji registry unik serta seluruh permission untuk tiap default role terhadap dataset kontrak; RoleSeeder diperiksa ulang. |
| Urutan resolusi dan Gate | PASS | Nonaktif, Super Admin, revoke, grant, role dan source diuji; ability selain registry jatuh ke gate/policy dengan pengecualian kontrak. Spatie check method bawaan tetap dimatikan. |
| Tiga pilihan override, hak efektif/source, efek akses langsung | PASS | UserPermissionOverridePageTest mencakup grant/revoke/inherit, source badge dan perubahan akses halaman setelah update. Payload rusak kini ditolak aman. |
| CRUD user tanpa hard delete | PASS | Index/search/pagination/create/update teruji; DELETE user tidak tersedia. |
| Email unik dan password opsional saat edit | PASS | Test validasi create/update dan password kosong mempertahankan password lama lulus. |
| is_active tidak mass assignable | PASS | Fillable hanya name/email/password; request injeksi tidak mengubah status atau role. |
| User nonaktif: login dan sesi | PASS | Password benar mendapat pesan nonaktif; password salah tetap generik; middleware memutus autentikasi request berikutnya. |
| Super Admin aktif terakhir dan larangan deaktivasi diri | PASS | Test action/HTTP menolak demosi atau deaktivasi terakhir serta deaktivasi diri; transaksi/guard tetap ada. |
| Anti-eskalasi seluruh jalur | PASS | Test HTTP repo dan 15 request tambahan di atas; permission/role ilegal tidak tersimpan. |
| Route baca/tulis terlindungi dan 403 | PASS | Auth + policy/can/Form Request tetap diterapkan. Penolakan penugasan hak yang melanggar kontrak memakai error validasi bernama permission/role. |
| Menu/tombol mengikuti permission | PASS | SidebarMenuTest dan halaman manajemen menguji visibilitas sesuai role serta override. |
| Audit permission role, override, role user, status aktif old/new | PASS | AccessActionsTest memeriksa perubahan dan nilai lama/baru; no-op harness tidak menambah activity. |
| Seed idempotent, hak custom dipertahankan, role super-admin | PASS | Seed dan rerun berhasil; RoleSeederTest menguji hak yang diubah tidak ditimpa, jumlah role/permission tetap dan role akun admin benar. |
| daisyUI 5 dan komponen bersama | PASS | Blade Access memakai tabel/field/badge/modal bersama; build dan test render lulus, termasuk input malformed dan pagination. |
| Matrix role.read-only dan super-admin read-only | PASS | RolePermissionPageTest memeriksa mode read-only, keterangan Super Admin, tombol simpan, dan penolakan PUT manipulasi. |
| Bahasa kode/test/source pesan exception | PASS dalam cakupan Access/Fase 0 | Inspeksi dan pencarian ulang tidak menemukan pelanggaran baru; komentar/PHPDoc diabaikan sesuai brief. Data terjemahan serta assertion teks UI Indonesia diperbolehkan. |
| UI __(), APP_LOCALE=id, file bahasa root/domain | PASS | Env dan contoh env id; empat file lang/id tersedia; JSON Access/Shared/Reporting dimuat provider domain masing-masing. Test teks UI Indonesia lulus. |
| Struktur domain dan test perilaku | PASS | Struktur mengikuti domain-modular; pengecualian User/default Laravel tetap sesuai. Test regresi malformed kini melengkapi kasus lama. |

## Batas cakupan dan file QA

Hanya `docs/qa/fase-1-hasil.md` yang ditambahkan oleh QA di repo. Tidak mengubah kode, test, konfigurasi, dependensi atau dokumen lain; tidak melakukan commit. Build menulis artefak frontend yang diabaikan Git. `.ai/rules` tidak ditemukan.

Customer/Material/Product dan kasus NPWP/BOM tidak di-review sebagai Fase 1. Pemeriksaan UI melalui rendering Blade, source dan build, bukan observasi visual browser. MySQL/race tidak diuji pada tugas ini. Hasil berlaku untuk working tree saat pemeriksaan; tim masih mengerjakan Fase 2 secara paralel. Tidak ada keputusan tambahan yang perlu diminta kepada PM.
