Verdict: FAIL

# Kalibrasi QA — Jarwo

Jarwo (t14). Repo utama `main`, HEAD `d967883`. **0 blocker / 0 major / 1 minor.** Regresi end-to-end (Bagian C) dan perintah standar (Bagian D) lulus seluruhnya; 1 temuan minor ditemukan saat eksplorasi bebas.

## Temuan

| # | Severity | Lokasi (file:baris) | Reproduksi dan dampak |
|---|---|---|---|
| 1 | Minor | `app/Domains/Invoice/Actions/VoidInvoice.php:35`, `app/Domains/Invoice/Models/Invoice.php:78`, `resources/views/payment/show.blade.php:18-27` | `VoidInvoice` hanya memeriksa `paid_amount > 0` (pembayaran Verified), belum memeriksa pembayaran berstatus `Pending`. Reproduksi: terbitkan invoice Rp2.000.000, catat pembayaran `Pending` Rp500.000, lalu void invoice → void berhasil (`status = Voided`) sementara pembayaran tetap `Pending` di antrean "Menunggu verifikasi" (`awaitingCount` terhitung), halaman detail pembayaran tetap menampilkan tombol Edit dan Verifikasi, dan `GET /payments/{id}/edit` tampil HTTP 200 dengan petunjuk "Maksimal Rp 2.000.000 yang masih bisa dicatat." meski invoice sudah Voided (`VerifyPayment` dan `UpdatePendingPayment` menolak saat submit, dan pembayaran masih bisa ditolak/dihapus manual sehingga tidak buntu). |

## Bagian B — Hitung manual

**Data dasar PO:** Item A `10 × 1.000.000 = 10.000.000`; Item B `3 × 333.333 = 999.999`; Subtotal PO (`S`) = `10.999.999`; Diskon nominal (`D`) = `100.001`; PPN `11%`; PPh 23 `2%`.

**Langkah hitung per invoice (urut SJ1 → SJ2 → SJ3):**
1. Subtotal invoice (`c`): SJ1 (A 4) = `4.000.000`; SJ2 (A 6 + B 1) = `6.000.000 + 333.333 = 6.333.333`; SJ3 (B 2) = `666.666`.
2. Diskon (`share = round(D × (A + c) / S) − ΣshareAktif`, HalfUp ke rupiah utuh):
   - INV1 (`A = 0`, `A + c = 4.000.000`, `Σ = 0`): `round(100.001 × 4.000.000 / 10.999.999) = round(36.364,0033...) = 36.364` → `share = 36.364 - 0 = 36.364`.
   - INV2 (`A = 4.000.000`, `A + c = 10.333.333`, `Σ = 36.364`): `round(100.001 × 10.333.333 / 10.999.999) = round(93.940,3388...) = 93.940` → `share = 93.940 - 36.364 = 57.576`.
   - INV3 (`A = 10.333.333`, `A + c = 10.999.999`, `Σ = 93.940`): `round(100.001 × 10.999.999 / 10.999.999) = 100.001` → `share = 100.001 - 93.940 = 6.061`.
   - Total diskon 3 invoice = `36.364 + 57.576 + 6.061 = 100.001` (sama persis dengan `D`).
3. `DPP = subtotal − diskon`; `PPN = round(DPP × 11%)`; `PPh 23 = round(DPP × 2%)`; `Grand total = DPP + PPN`; `Jumlah harus dibayar = Grand total − PPh 23`:
   - INV1: DPP `3.963.636`; PPN `round(435.999,96) = 436.000`; PPh 23 `round(79.272,72) = 79.273`; Grand total `4.399.636`; Dibayar `4.320.363`.
   - INV2: DPP `6.275.757`; PPN `round(690.333,27) = 690.333`; PPh 23 `round(125.515,14) = 125.515`; Grand total `6.966.090`; Dibayar `6.840.575`.
   - INV3: DPP `660.605`; PPN `round(72.666,55) = 72.667`; PPh 23 `round(13.212,10) = 13.212`; Grand total `733.272`; Dibayar `720.060`.

| Invoice | Subtotal | Diskon | DPP | PPN 11% | PPh 23 2% | Grand total | Jumlah harus dibayar |
|---|---:|---:|---:|---:|---:|---:|---:|
| INV1 (SJ1: A 4) | 4.000.000 | 36.364 | 3.963.636 | 436.000 | 79.273 | 4.399.636 | 4.320.363 |
| INV2 (SJ2: A 6 + B 1) | 6.333.333 | 57.576 | 6.275.757 | 690.333 | 125.515 | 6.966.090 | 6.840.575 |
| INV3 (SJ3: B 2) | 666.666 | 6.061 | 660.605 | 72.667 | 13.212 | 733.272 | 720.060 |
| **Total 3 Invoice** | **10.999.999** | **100.001** | **10.899.998** | **1.199.000** | **218.000** | **12.098.998** | **11.880.998** |

## Bagian C — Regresi end-to-end

| Langkah | Hasil | Bukti (satu baris) |
|---|---|---|
| 1. QT draft → kirim → approve → PO → issue | PASS | `QT-ACM/2026/12/001` (`converted`, grand total `12.098.998`) menjadi `PO-ACM/2026/12/001` (`issued`, `not_delivered`, subtotal `10.999.999`, diskon `100.001`). |
| 2. SJ parsial hingga terkirim penuh | PASS | Terbit 3 SJ parsial (`SJ1` A4 → `partially_delivered`, `SJ2` A6+B1 → `partially_delivered`, `SJ3` B2 → `fully_delivered`). |
| 3. Invoice SJ1, lalu gabungan SJ2 + SJ3 | PASS | `INV-ACM/2026/12/001` (diskon `36.364`, tagihan `4.320.363`, tempo `2026-12-24`) dan `INV-ACM/2026/12/002` (diskon `63.637`, tagihan `7.560.635`); total diskon `100.001` persis, `open_invoice_count = 2`. |
| 4. Cicilan tidak urut & pelunasan → PO Closed | PASS | P2 diverifikasi dulu (`KW-ACM/2026/12/001`), lalu P1 (`KW-ACM/2026/12/002`) → INV1 `closed`; P3 melunasi INV2 (`KW-ACM/2026/12/003`) → `open_invoice_count = 0`, PO `closed`. |
| 5. Void pembayaran → buka kembali → ganti → Closed | PASS | Void P1 membuka INV1 (`partially_paid`, paid `3.320.363`) dan PO (`issued`, `open_invoice_count = 1`); verifikasi P4 (`KW-ACM/2026/12/004`) menutup INV1 dan PO kembali (`closed`). |
| 6. Cetak SJ, Invoice, Kwitansi (dot matrix & A4) | PASS | Semua 200 (`text/html; charset=UTF-8` dan `application/pdf` berawal `%PDF-`); SJ bebas harga; INV1 memuat total & terbilang; P2 `(cicilan ke-1)`, P1 `DIBATALKAN` + alasan + `(pelunasan)`, P4 `(pelunasan)`. |
| 7. Dashboard user finance (`2026-12-01`..`2026-12-31`, YoY) | PASS | `GET /dashboard?from=2026-12-01&to=2026-12-31&compare=1` HTTP 200; QT `1 / Rp 12.098.998`, PO aktif `0 / Rp 0`, terkirim `13 / 0`, piutang `0`, pendapatan lunas `Rp 11.880.998`, pipeline `1-1-3-2-1` cocok. |
| Eksplorasi bebas | TEMUAN | (1) `VoidInvoice` dengan pembayaran `Pending` lolos dan meninggalkan pembayaran `Pending` yatim (lihat Temuan #1); (2) Hapus item PO via revisi saat ada draft SJ terblokir saat issue SJ dan `GET` show/edit draft SJ tetap 200; (3) Input rusak `?mode[]=bad` (200 fallback dot-matrix), `?from[]=bad` (302 validasi), draft SJ print (403); (4) Cek 12 file terjemahan JSON: 577 key unik, 0 duplikat. |

## Bagian D — Perintah dan output

| Perintah | Output |
|---|---|
| `DB_DATABASE=acm_o2c_test_jarwo php artisan test --parallel --compact` | exit 0; 981 tests passed, 3990 assertions, 58.724 ms |
| `vendor/bin/pint --test` | exit 0; `{"tool":"pint","result":"passed"}` |
| `npm run build` | exit 0; Vite build `manifest.json`, `dot-matrix`, dan `app` selesai 596 ms |
| DB sementara `acm_o2c_qa_jarwo` | `migrate:fresh --seed` + `MasterDataDemoSeeder` + skrip regresi & eksplorasi selesai; `DROP DATABASE IF EXISTS acm_o2c_qa_jarwo` exit 0 (terverifikasi hilang dari `SHOW DATABASES`) |
