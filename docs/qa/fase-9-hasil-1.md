Verdict: FAIL

# QA Fase 9 — Dashboard

Wardoyo (t11). Worktree `aryana-o2c-lara-fase9`, branch `phase-9-dashboard`, HEAD `f5418d9`. **0 blocker / 0 major / 2 minor.**

| # | Severity | Lokasi | Temuan |
|---|---|---|---|
| 1 | Minor | `app/Domains/Access/Http/Controllers/AuthenticatedSessionController.php:31` | Saat guest membuka `/dashboard` lalu login sebagai sales dengan override revoke `dashboard.read`, redirect intended mengirimnya kembali ke dashboard dan menghasilkan 403. Kontrak meminta tujuan login mengikuti LandingRoute. GET `/` dengan akun yang sama berhasil mengarah ke `/quotations`. Akses langsung `/dashboard` setelah login tetap harus 403. |
| 2 | Minor | `tests/Feature/Reporting/DashboardMetricsTest.php`, `DashboardTest.php` | Cakupan lemah: K1/K4 memakai invoice berstatus Issued dengan `paid_amount>0` sebagai pengganti PartiallyPaid dan tidak menguji due tepat hari ini. K2 hanya mengunci kedua batas secara eksplisit untuk quotation. K3 menguji tanggal kabisat di value object dan persentase di HTTP secara terpisah. L1 menguji GET home, tetapi tidak POST login dengan intended dashboard. |

| ID | Hasil | Bukti |
|---|---|---|
| K1 | PASS manual | QT 5, Rp1.500 = 100+200+300+400+500. PO aktif 1/Rp10.000. Terkirim 14 = 4+10, sisa 6 = 10−4. Pendapatan lunas Rp700. Pipeline QT/PO/SJ/INV/PO Closed = 5/2/8/4/1. Angka SJ = 1 fixture langsung + 7 SJ Issued yang dibuat otomatis oleh factory invoice pada hari batas. Draft/Voided dikecualikan. |
| K2 | PASS manual + inspeksi | Rentang 29 Feb–1 Mar 2028 menerima kedua batas. QT, PO, SJ, dan invoice bertanggal 2 Mar tidak masuk metriknya. Semua agregasi memakai `document_date`; test QT juga menguji hari sebelum awal. |
| K3 | PASS manual + HTTP suite | 29 Feb–1 Mar 2028 bergeser ke 28 Feb–1 Mar 2027. QT Rp1.500 vs Rp1.000 = +50%. Pembanding nol memberi null, HTTP menguji tampilan garis dan persentase. |
| K4 | PASS manual | Issued dan PartiallyPaid memberi Rp500+(Rp800−Rp300)+Rp200 = Rp1.200 dari 3 invoice. Hanya due kemarin lewat jatuh tempo, 1/Rp500. Due hari ini, besok, serta Closed tidak ikut. |
| L1 | FAIL sebagian | Suite memeriksa role default, revoke, halaman tanpa modul 200, dan akses langsung 403. Login biasa dengan revoke mengikuti home ke quotation. Login setelah guest membuka dashboard menghasilkan temuan #1. |
| M1 | PASS | Array, tanggal mustahil/tidak valid, dan rentang terbalik menghasilkan redirect dengan validation errors. |
| Q1 | PASS | Tinker mencatat 10 query untuk dua periode. Suite membatasi 5 per periode dan maksimal 15 untuk request YoY. |
| T1 | LEMAH | Celah cakupan tercatat pada temuan #2. |
| Browser | SKIP | Narto memeriksa render HTML. |

- Dari worktree: `DB_DATABASE=acm_o2c_test_wardoyo php artisan test --parallel --compact` exit 0, 911 test lulus, 3.615 assertion. `vendor/bin/pint --test` exit 0.
- Migrasi, seed, Tinker dan HTTP kernel memakai MySQL sementara `acm_o2c_qa`. DROP exit 0 dan jumlah schema tersisa 0.
