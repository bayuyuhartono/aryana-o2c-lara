Verdict: FAIL

# QA Fase 7 — Pembayaran, Closing & Kwitansi

Wardoyo (t11). **0 blocker / 1 major / 0 minor.** Fixture cocok dengan brief. Tiap invoice Rp1.000.000 + PPN Rp110.000 = Rp1.110.000. Cicilan 40% Rp444.000, sisa Rp666.000.

| # | Severity | Lokasi | Temuan |
|---|---|---|---|
| 1 | Major | `app/Domains/Invoice/Actions/IssueInvoice.php:38`, `app/Domains/Invoice/Listeners/RefreshInvoicePaidAmount.php:31` | PO dengan diskon 100% bisa diterbitkan, dikirim penuh dan ditagih penuh. Kedua invoice ber-`amount_due=0` tetap Issued, `open_invoice_count=2`, dan PO tetap Issued. Mencatat Rp1 ditolak oleh batas sisa, sementara nominal Rp0 tidak valid. Tidak ada jalur normal untuk menutup transaksi tanpa tagihan. Kontrak perlu menetapkan perlakuan eksplisit untuk kasus Rp0 karena cabang paid=0 dan paid=amount_due bertemu. |

| ID | Hasil review | Bukti |
|---|---|---|
| P1 | PASS | Pending Rp444.000 menyisakan Rp666.000, verifikasi memberi KW bulan pembayaran dan PartiallyPaid. |
| P2 | PASS | Pelunasan menutup INV1, label tepat, pembayaran lanjut ditolak dan tombol hilang. |
| P3 | PASS | Lebih bayar dan Pending kedua yang melewati batas ditolak. Batas tepat diterima. |
| P4 | PASS | Nominal paksa di atas sisa ditolak tanpa nomor maupun row counter KW. |
| P5 | PASS | Alasan wajib, status Rejected tanpa KW dan seluruh sisa bisa dicatat kembali. |
| P6 | PASS | PO tetap Issued saat baru INV1 lunas dan Closed setelah INV2 lunas. |
| P7 | PASS | Void membuka INV2 dan PO, nomor berlanjut dari 002 ke 003. |
| P8 | PASS | Sisa kirim dan SJ belum ditagih diuji terpisah, keduanya menjaga PO Issued. |
| P9 | PASS | Void invoice tertagih ditolak, lalu berhasil setelah void pembayaran. Open invoice count 2→1. |
| P10 | PASS | Revisi, void, create SJ, dan create invoice ditolak dari PO Closed. |
| P11 | PASS | Invoice Draft dan Voided menolak pembayaran. |
| P12 | PASS | Kedua hasil terbilang cocok persis. |
| A1 | PASS | Finance semua aksi sukses melalui gabungan A1, P1/P5/P7 HTTP. Sales/management hanya baca, PPIC/tanpa hak 403 pada sepuluh route. |
| M1 | PASS | Dataset array, desimal, negatif, dan metode invalid memberi 422/render ulang. Array alasan dan kasus edit juga diuji. |
| Browser | SKIP | Sesuai arahan. |

Eksplorasi Tinker di `acm_o2c_qa` mengonfirmasi Closed → PartiallyPaid saat cicilan terakhir di-void, pembayaran ulang dengan sisa kirim mempertahankan PO Issued, dan revisi qty 3→2 menutup PO kembali. Setelah void kedua pembayaran dan invoice, SJ kembali Uninvoiced dan qty tertagih turun 2→1. Tagih ulang lalu bayar menutup PO lagi dengan KW 005. Kwitansi void menyimpan nomor lama 002/003/004. Kasus Rp0 menghasilkan temuan #1.

## Output

- `migrate:fresh --seed` dan Tinker pada `acm_o2c_qa` selesai. `DROP DATABASE acm_o2c_qa` exit 0, schema tersisa 0.
- Percobaan awal suite gagal karena `tests/Feature/NartoTmp/UiCheckTest.php` hilang sebelum worker membacanya. Pint awal menandai format file sementara yang sama.
- `DB_DATABASE=acm_o2c_test_wardoyo php artisan test --parallel --compact` ulang exit 0, 870 test lulus, 3.503 assertion, 51.107 ms.
- `vendor/bin/pint --test` ulang exit 0, passed. `npm run build` exit 0, 445 ms.
