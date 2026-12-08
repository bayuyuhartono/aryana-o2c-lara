Verdict: FAIL

# Hasil QA ulang Fase 0 — Fondasi

Tanggal: 2026-12-09. Pemeriksa: Wardoyo (QA), penugasan Narto (PM).

Acuan: `docs/qa/fase-0.md`, laporan sebelumnya `docs/qa/fase-0-hasil-1.md`, `docs/prd.md` §3/§5.5/§6, keputusan mengikat `docs/prd-review.md`, Fase 0 `docs/plan.md`, dan skill `.claude/skills/` yang telah dibaca pada audit awal: domain-modular, daisyui-blade, laravel-best-practices, testing-best-practices.

**Jumlah temuan terbuka: 0 blocker / 0 major / 1 minor.** Dua major sebelumnya ditutup. Minor sebelumnya sebagian diperbaiki; cakupan kontrak palet/hover belum ditambahkan. Tidak ditemukan regresi fungsional pada pemeriksaan ini. Verdict FAIL mengikuti checklist yang masih mewajibkan test setiap aturan, bukan karena ditemukan warna implementasi yang salah.

QA tidak mengubah kode, konfigurasi, dependensi, atau test. Hanya laporan ini ditambahkan; build menghasilkan ulang artefak frontend yang diabaikan Git. `.ai/rules` tidak ditemukan.

## Tabel temuan

| # | Severity (blocker/major/minor) | File:line | Temuan | Cara reproduksi |
|---|---|---|---|---|
| 1 | minor | `tests/Feature/Reporting/DashboardTest.php:20`; `resources/css/app.css:77` | Sisa temuan #3 audit awal: belum ada test kontrak warna tema dan hover primary `#1D4ED8`. Assertion baru hanya memastikan atribut `data-theme="acm"`; warna atau override hover dapat berubah tanpa assertion ini mendeteksinya. Implementasi CSS saat ini sesuai PRD berdasarkan inspeksi; masalahnya adalah cakupan regresi yang diwajibkan bagian Test brief. | Jalankan `rg -n 'theme\|hover\|2563\|1d4\|primary\|palette\|palet' tests` dengan pola regex alternatif (mis. `rg -n 'theme|hover|2563|1d4|primary|palette|palet' tests`). Hasil terkait tema hanya assertion `data-theme` dan tone badge. Periksa seluruh suite: tidak ada pemeriksaan nilai warna/hover. Tambahkan pemeriksaan kontrak CSS hasil build atau perilaku computed style yang memverifikasi palet PRD dan hover, termasuk tombol disabled tidak menerima hover aktif. Tidak perlu memasang dependensi baru tanpa persetujuan. |

## Verifikasi tiga temuan sebelumnya

| Temuan awal | Status | Bukti |
|---|---|---|
| #1 — diskon melebihi subtotal invoice penutup | CLOSED | Kalkulator memakai selisih pembulatan kumulatif sesuai instruksi PM terbaru. Test regresi subtotal `[1,1,1,1,1,1,1,1,2]`, diskon `4`, mengharapkan `[0,1,0,1,0,0,1,0,1]` dan menghitung tiap invoice tanpa exception. Dataset tambahan mencakup diskon nol/penuh, satu invoice, subtotal kecil, dan nilai besar. Test bertahap dan sekaligus konsisten. |
| #2 — akun contoh dengan password bawaan | CLOSED | `DatabaseSeeder` sekarang hanya memanggil TaxRateSeeder dan SuperAdminSeeder. `DatabaseSeederTest` memastikan hanya email admin yang dibuat dan login `test@example.com` ditolak. Seed database sementara juga berhasil. Ini memverifikasi seed baru; tidak mengklaim menghapus akun contoh dari database lama yang sudah pernah di-seed. |
| #3 — cakupan test perilaku | PARTIALLY CLOSED | `BladeComponentsTest` mencakup tabel kosong/berisi, label/class badge, modal POST/DELETE + CSRF, field valid/error, old input dan tidak mengisi ulang password. Login HTTP memakai akun hasil seeder dan akses dashboard sudah diuji. `DashboardTest` memeriksa pemilihan tema acm. Kontrak nilai palet/hover masih terbuka pada temuan minor di atas. |

Perubahan distribusi pembulatan dari cara lama diterima sesuai instruksi QA ulang PM: `round(D × cum_i / S) − round(D × cum_(i−1) / S)`. Tidak dilaporkan sebagai pelanggaran keputusan pembulatan lama.

## Perintah wajib dan output ringkas

Migration menggunakan SQLite sementara `/private/tmp/aryana-qa-fase-0.sqlite` yang dibuat pada audit pertama, agar database aplikasi tidak tersentuh. Suite menggunakan SQLite `:memory:` sesuai `phpunit.xml`.

| Perintah | Exit code | Output ringkas |
|---|---|---|
| `DB_CONNECTION=sqlite DB_DATABASE=/private/tmp/aryana-qa-fase-0.sqlite DB_URL= php artisan migrate:fresh --seed --no-interaction` | 0 | Drop tabel DONE; 7 migration DONE; TaxRateSeeder DONE; SuperAdminSeeder DONE. |
| `php artisan test --compact` | 0 | `{"tool":"pest","result":"passed","tests":85,"passed":85,"assertions":232,"duration_ms":2375}` |
| `vendor/bin/pint --test` | 0 | `{"tool":"pint","result":"passed"}` |
| `npm run build` | 0 | Vite 8.4.2; daisyUI 5.8.3; 3 modules transformed; built in 300ms. CSS 112.97 kB, gzip 18.42 kB. Pemberitahuan optional fontaine untuk optimized font fallbacks tetap muncul; tidak menggagalkan build. |

Pemeriksaan tambahan: `composer show --direct`, diff dependensi, `php artisan route:list --except-vendor --no-interaction`, pencarian class daisyUI v4 dan query di Blade, serta inspeksi struktur/source dan seluruh test yang relevan. Pencarian class v4/query Blade tidak menemukan kecocokan (exit 1 berarti tidak ada hasil).

## Checklist ulang dan regresi

| Aturan | Hasil | Bukti |
|---|---|---|
| Format QT/PO/SJ/INV/KW | PASS | Lima dataset `GenerateDocumentNumberTest` memeriksa nomor lengkap. |
| Reset bulanan dari tanggal dokumen | PASS | Test beda bulan/tahun dan backdate dengan waktu input dibekukan. |
| Row lock dalam transaksi + unique index | PASS (inspeksi) | Action memakai `DB::transaction`, `insertOrIgnore`, `lockForUpdate`; unique `(document_type, year, month)` ada. Race MySQL tetap Fase 11 sesuai PM. |
| Nomor tidak dipakai ulang | PASS pada layanan fondasi | Test pemanggilan berurutan dan nomor berikutnya setelah nomor sebelumnya diambil. Integrasi issue/void dokumen menyusul fase dokumen. |
| Uang tidak memakai float | PASS | BigDecimal/BigNumber; input int/string; Rupiah scale 0, HalfUp. |
| Diskon nominal dan persen | PASS | Test nilai tetap, persen pecahan, penolakan diskon melebihi subtotal/persen invalid. |
| PPN ditambah, PPh23 dipotong dari DPP setelah diskon | PASS | Test nilai DPP, grandTotal, amountDue dan pembulatan pajak. |
| Prorata berdasarkan nilai, jumlah diskon tepat | PASS | Test regresi #1 dan dataset tambahan lulus; diskon tiap invoice tidak negatif/tidak melebihi subtotal; jumlah diskon tepat. Selisih pajak per invoice ±Rp1 bukan bug sesuai PM. |
| Tarif bertanggal berlaku | PASS | Migration dan model tersedia; lookup memilih tanggal terbaru yang ≤ tanggal dokumen. |
| Seed PPN 11%, PPh23 2% | PASS | Test seeder + lookup dan perintah seed berhasil. |
| Lookup sebelum/tepat/setelah tanggal berlaku | PASS | Dataset tanggal dan test pajak berbeda serta belum ada tarif lulus. |
| Activitylog v5 dan audit old/new | PASS | v5.1.7; trait/config API v5; test nilai lama/baru, user, subject, timestamp dan no-op lulus. |
| Super Admin bisa login | PASS | Login HTTP dari SuperAdminSeeder dan DatabaseSeeder, authenticated identity dan dashboard diperiksa. |
| Password seed melalui env | PASS | Override konfigurasi, hash, penolakan production tanpa password dan tidak menimpa password lama diuji. Fallback lokal sesuai catatan PM; akun contoh sudah tidak dibuat. |
| Login sukses/gagal | PASS | Kredensial valid, salah, email tidak dikenal, required/email validation teruji. |
| Rate limit | PASS | Setelah 5 gagal, percobaan dengan password benar tetap ditolak selama lockout. |
| Session regenerate | PASS | Test membandingkan session ID sebelum/sesudah login; controller regenerate saat sukses. |
| Logout | PASS | POST logout, assert guest dan redirect login; controller invalidate session + regenerate CSRF token. |
| Guest redirect login | PASS | Dashboard dan logout terlindungi auth; guest diarahkan ke login. |
| Tema acm dan palet PRD, hover primary | PASS pada inspeksi implementasi | Kedua layout memilih acm. CSS memuat white/slate canvas, primary #2563EB, hover #1D4ED8, highlight #EFF6FF, teks/border sesuai PRD. Test pemilihan tema ada; test kontrak warna belum ada (temuan #1). |
| Class daisyUI 5 | PASS pada inspeksi | Komponen memakai fieldset, input, badge-soft, dialog/modal, menu-active/menu-disabled; pencarian class v4 tidak menemukan hasil. |
| Komponen bersama | PASS | Tabel, field/error, badge, modal tersedia dan kini punya test rendering/branch perilaku. |
| Struktur domain | PASS | Access/Reporting/Shared; pengecualian User/base controller/AppServiceProvider sesuai skill. Domain routes dimuat provider middleware web dan provider terdaftar. Tidak ditemukan query bisnis di Blade. |
| Hanya empat dependensi produksi baru | PASS | Diff composer.json hanya menambah dompdf 3.1.2, excel 4.0.7, activitylog 5.1.7, permission 8.6.0. Laravel terpasang 13.45.0; paket JS sesuai package.json, tanpa perubahan dependency oleh QA. |
| Setiap aturan punya test perilaku | FAIL sebagian | 85 test lulus; sisa kontrak palet/hover belum dicakup. Pengecualian inspeksi lock/unique index SQLite mengikuti keputusan PM. |

Pemeriksaan UI dilakukan melalui rendering Blade pada test, source CSS, dan build; tidak mencakup observasi visual/computed style browser. Tidak melakukan race MySQL, deploy, atau perubahan data aplikasi. Hasil berlaku untuk working tree saat audit, termasuk implementasi yang belum di-commit.

## Keputusan PM (Narto, 2026-12-09)

Temuan minor #1 (tidak ada test kontrak warna/hover) **di-waive**. Sejak revisi #3 PM sudah memutuskan palet dan hover cukup diperiksa lewat inspeksi CSS, tapi keputusan itu belum tertulis di brief QA. QA mengonfirmasi CSS sesuai PRD. **Fase 0 dinyatakan PASS.**
