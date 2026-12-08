Verdict: FAIL

# Hasil QA Fase 0 — Fondasi

Tanggal: 2026-12-09. Pemeriksa: Wardoyo (QA), penugasan Narto (PM).

Acuan: `docs/qa/fase-0.md`, `docs/prd.md`, keputusan mengikat `docs/prd-review.md`, Fase 0 `docs/plan.md`, serta skill `domain-modular`, `daisyui-blade`, `laravel-best-practices`, dan `testing-best-practices` di `.claude/skills/`.

**Jumlah temuan: 0 blocker / 2 major / 1 minor.** Fase 0 perlu dikembalikan ke developer. Tidak ada kode aplikasi, konfigurasi, atau test yang diubah oleh QA; hanya laporan ini ditambahkan. Build menghasilkan ulang artefak frontend yang diabaikan Git.

## Tabel temuan

| # | Severity (blocker/major/minor) | File:line | Temuan | Cara reproduksi |
|---|---|---|---|---|
| 1 | major | `app/Domains/Shared/Support/DocumentCalculator.php:80` | Sisa pembulatan diskon dapat melebihi subtotal invoice penutup. PO subtotal Rp10 dengan diskon Rp4 dan subtotal invoice `[1,1,1,1,1,1,1,1,2]` menghasilkan alokasi `[0,0,0,0,0,0,0,0,4]`. Invoice terakhir hanya Rp2 sehingga `calculate()` menolak diskon Rp4. Total diskon memang tepat Rp4, tetapi rangkaian invoice valid tidak bisa selesai dihitung. Bukan selisih pajak ±Rp1 yang diizinkan PM. | Panggil `prorateDiscount('4', ['1','1','1','1','1','1','1','1','2'])`, lalu `calculate(['2'], Discount::nominal('4'))`. Aktual: `InvalidArgumentException: Diskon Rp 4 melebihi subtotal Rp 2.` Tambahkan penanganan pembulatan yang menjaga alokasi tiap invoice tetap valid dan test regresinya; bila perlu keputusan tambahan PM tentang distribusi koreksi. |
| 2 | major | `database/seeders/DatabaseSeeder.php:25`; `database/factories/UserFactory.php:31` | Seeder utama selalu membuat akun contoh `test@example.com` dengan password tetap `password`, tanpa batasan environment atau konfigurasi env. Sesudah login Fase 0 tersedia, akun ini dapat lolos autentikasi. Guard production pada SuperAdminSeeder tidak mencegah akun contoh dibuat apabila password admin production sudah dikonfigurasi. Tidak ada role admin yang diklaim untuk akun contoh; masalahnya adalah akses autentikasi memakai kredensial publik. | Jalankan migration + seed pada DB sementara, lalu `Auth::validate(['email' => 'test@example.com', 'password' => 'password'])`. Aktual `true`. Telusuri `DatabaseSeeder::run()`: factory dipanggil tanpa pemeriksaan environment. Hapus akun contoh dari seed operasional atau batasi secara eksplisit untuk kebutuhan development/test. |
| 3 | minor | `tests/Feature/Reporting/DashboardTest.php:12`; `tests/Feature/Shared/SuperAdminSeederTest.php:10`; `tests/Unit/Shared/DocumentCalculatorTest.php:114` | Checklist mewajibkan test perilaku untuk setiap aturan. Belum ada test komponen bersama (empty state tabel, badge, modal, dan rendering error field), kontrak palet/hover tema, atau login HTTP memakai akun hasil seeder. Test dashboard hanya memeriksa nama dan link logout; test seeder memeriksa hash. Kasus pembulatan pada temuan #1 juga belum dicakup. | Periksa seluruh `tests/Feature` dan `tests/Unit`: login sukses menggunakan user factory, bukan akun seeder; tidak ada pemanggilan/render assertion komponen tabel/badge/modal atau pemeriksaan CSS tema/hover. Suite tetap 58/58 hijau meskipun reproduksi #1 gagal. Tambahkan cakupan perilaku yang hilang, tanpa menggandakan test framework. |

## Perintah wajib dan hasil

Database migration dijalankan pada SQLite terpisah `/private/tmp/aryana-qa-fase-0.sqlite`, bukan database lokal aplikasi. File kosong disiapkan terlebih dahulu. Test suite memakai SQLite `:memory:` sesuai `phpunit.xml`.

| Perintah | Exit code | Output ringkas |
|---|---|---|
| `DB_CONNECTION=sqlite DB_DATABASE=/private/tmp/aryana-qa-fase-0.sqlite DB_URL= php artisan migrate:fresh --seed --no-interaction` | 0 | 7 migration DONE; `TaxRateSeeder` DONE; `SuperAdminSeeder` DONE. |
| `php artisan test --compact` | 0 | `{"tool":"pest","result":"passed","tests":58,"passed":58,"assertions":109,"duration_ms":1984}` |
| `vendor/bin/pint --test` | 0 | `{"tool":"pint","result":"passed"}` |
| `npm run build` | 0 | Vite 8.4.2, daisyUI 5.8.3; 3 modules transformed; built in 287ms; CSS 112.97 kB (gzip 18.42 kB). Ada pemberitahuan optional `fontaine` untuk optimized font fallbacks; build tetap berhasil. Tidak memasang dependensi tambahan. |

Pemeriksaan tambahan read-only atas data hasil seed melalui `Auth::validate()`:

```text
superadmin@acm.local: credentials accepted
test@example.com: credentials accepted
```

Reproduksi kalkulator (tanpa bootstrap framework atau perubahan data):

```sh
php -r 'require "vendor/autoload.php"; $calculator = new App\Domains\Shared\Support\DocumentCalculator; $shares = $calculator->prorateDiscount("4", ["1", "1", "1", "1", "1", "1", "1", "1", "2"]); echo json_encode(array_map(strval(...), $shares)), PHP_EOL; try { $calculator->calculate(["2"], App\Domains\Shared\Data\Discount::nominal(end($shares))); } catch (Throwable $error) { echo get_class($error), ": ", $error->getMessage(), PHP_EOL; }'
```

```text
["0","0","0","0","0","0","0","0","4"]
InvalidArgumentException: Diskon Rp 4 melebihi subtotal Rp 2.
```

## Hasil checklist

| Area | Hasil | Bukti dan batas pemeriksaan |
|---|---|---|
| Format QT/PO/SJ/INV/KW | PASS | Enum lima jenis; dataset `GenerateDocumentNumberTest` menguji hasil lengkap `KODE-ACM/YYYY/MM/XXX`. |
| Reset berdasarkan tanggal dokumen | PASS | Test bulan, tahun, dan backdate dengan waktu input dibekukan. |
| Transaksi, row lock, unique index | PASS (inspeksi) | `GenerateDocumentNumber::handle()` memakai `DB::transaction`, `insertOrIgnore`, `lockForUpdate`; migration counter punya unique `(document_type, year, month)`. Race MySQL ditunda Fase 11 sesuai PM. |
| Nomor tidak dipakai ulang | PASS pada layanan fondasi | Test pemanggilan berurutan menghasilkan nomor berikutnya; tidak ada jalur decrement. Integrasi issue/void dokumen belum bagian implementasi Fase 0. |
| Uang tanpa float; HalfUp rupiah utuh | PASS | BigDecimal/BigNumber dengan input int/string; `Rupiah::SCALE = 0`, `RoundingMode::HalfUp`; test nominal dan format Rupiah. |
| Diskon nominal/persen; PPN dan PPh 23 | PASS untuk kasus tercakup | Test DPP setelah diskon, `grandTotal = DPP + PPN`, `amountDue = grandTotal - PPh23`, persentase invalid, diskon melebihi subtotal. |
| Prorata dan pembulatan | FAIL | Prorata berdasarkan nilai dan jumlah diskon tepat sudah dites, tetapi kasus temuan #1 menghasilkan invoice penutup yang tidak dapat dihitung. |
| Tarif dengan tanggal berlaku dan seed | PASS | Unique jenis/tanggal, lookup latest tanggal ≤ dokumen; test sebelum/tepat/setelah perubahan, jenis pajak, tarif tidak tersedia, seed PPN 11% dan PPh23 2%. |
| Activitylog v5 old/new/user/waktu | PASS | Terpasang v5.1.7; trait memakai API v5 dan `attribute_changes`; test audit perubahan tarif memeriksa old/new, causer, subject, timestamp serta no-op. |
| Super Admin dan password env | PASS, dengan temuan akun tambahan | Hash, env override, penolakan production tanpa password, tidak menimpa password lama teruji. Kredensial lokal PM diterima guard. Fallback lokal yang disebut PM tidak dilaporkan sebagai bug. Akun contoh tambahan dilaporkan di #2. |
| Login/logout dan middleware | PASS | Test sukses/gagal/unknown email/validasi, lockout setelah 5 gagal, session ID berubah, logout, guest redirect, authenticated guest-route redirect. `route:list` menunjukkan login GET/POST, logout POST, dashboard terlindungi auth. |
| Tema dan komponen UI | PASS pada inspeksi source; cakupan test kurang | Tema `acm` pada kedua layout, palet PRD termasuk highlight, muted, border dan override hover primary `#1D4ED8` tersedia. Field, tabel, status badge, dialog konfirmasi, flash, navbar/sidebar tersedia dan memakai class daisyUI 5. Rendering visual dan interaksi browser belum diverifikasi; #3 mencatat cakupan yang hilang. |
| Struktur domain | PASS | PHP bisnis ada di Access, Reporting, Shared. User/base controller/AppServiceProvider mengikuti pengecualian skill; route domain berada di domain dan dimuat provider middleware web. Factory/seeder/migration/test/view berada pada lokasi yang diizinkan. Shared berisi fondasi lintas domain yang memang diminta Fase 0. |
| Dependensi | PASS | `composer show --direct`: Laravel 13.45.0, activitylog 5.1.7, permission 8.6.0, dompdf 3.1.2, excel 4.0.7. Diff `composer.json` hanya menambah empat paket produksi yang disetujui; dependency transitif tidak dihitung sebagai tambahan langsung. daisyUI sudah ada di package.json. |
| Setiap aturan punya test perilaku | FAIL | Mayoritas kontrak fondasi sudah teruji; celah dirangkum pada #3 dan kasus #1 belum menjadi test regresi. |

Tidak ditemukan `.ai/rules` pada snapshot pemeriksaan. Tidak menjalankan formatter yang menulis ulang source, tidak menambah dependensi/test, dan tidak menguji race MySQL yang secara eksplisit dijadwalkan Fase 11. Verdict berlaku untuk working tree saat audit, termasuk file implementasi yang belum di-commit.
