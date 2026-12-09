Verdict: FAIL

# QA Fase 6 — Invoice

Wardoyo (t11). **0 blocker / 0 major / 1 minor.** Temuan menyangkut cakupan acceptance test yang diwajibkan kontrak.

| # | Severity | Lokasi | Temuan |
|---|---|---|---|
| 1 | Minor | `tests/Feature/Invoice/InvoiceAcceptanceTest.php:66,167,267,283` | Beberapa ekspektasi belum dikunci oleh test. V2 tidak memeriksa status Invoiced pada ketiga SJ. V11 mengecek harga dan void SJ sesudah void invoice, tetapi belum membuktikan diskon bisa direvisi kembali. V14 memakai pencarian teks umum untuk badge positif dan substring class yang rapuh untuk badge negatif (model dan filter sudah diuji). A1 belum menguji finance berhasil menyimpan edit dan menghapus draft melalui HTTP. |

## Hitung manual

Subtotal PO = 10 × 1.000.000 + 3 × 333.333 = **10.999.999**. Diskon 100.001. Pembulatan kumulatif dari SJ1 ke SJ3 adalah 36.364, 93.940, 100.001, jadi bagian diskon 36.364, 57.576, 6.061. DPP = subtotal − diskon, PPN/PPh dibulatkan HalfUp dari DPP, grand total = DPP + PPN, dan amount due = grand total − PPh.

| Dokumen | Subtotal | Diskon | DPP | PPN 11% | PPh 2% | Grand total | Amount due |
|---|---:|---:|---:|---:|---:|---:|---:|
| SJ1 | 4.000.000 | 36.364 | 3.963.636 | 436.000 | 79.273 | 4.399.636 | 4.320.363 |
| SJ2 | 6.333.333 | 57.576 | 6.275.757 | 690.333 | 125.515 | 6.966.090 | 6.840.575 |
| SJ3 | 666.666 | 6.061 | 660.605 | 72.667 | 13.212 | 733.272 | 720.060 |
| SJ2+SJ3 dalam satu invoice | 6.999.999 | 63.637 | 6.936.362 | 763.000 | 138.727 | 7.699.362 | 7.560.635 |
| PO | 10.999.999 | 100.001 | 10.899.998 | 1.199.000 | 218.000 | 12.098.998 | 11.880.998 |

## Review acceptance

| ID | Hasil | Bukti atau celah |
|---|---|---|
| V1 | PASS | Item, seluruh angka SJ1, nomor 001, due 10 Des + 14 = 24 Des cocok. HTTP juga menguji render. |
| V2 | LEMAH | Tiga baris gabungan, subtotal, diskon Rp63.637 dan total Rp100.001 benar. Qty PO 10/3 diperiksa. Flag ketiga SJ belum ditegaskan. |
| V3 | PASS | Action menolak SJ asing sendiri/campuran. POST manipulasi SJ asing diuji di M1. |
| V4 | PASS | Draft, Voided, dan Invoiced masing-masing ditolak. |
| V5 | PASS | Dua draft bisa dibuat. Issue kedua ditolak per SJ, nomor null dan counter tetap 1. |
| V6 | PASS | Tiga share sesuai tabel, pengganti SJ2 Rp57.576, total aktif persis Rp100.001 dan rentang diperiksa. |
| V7 | PASS | SJ kembali Uninvoiced, invoiced qty A turun 4→0 dan tombol kembali via HTTP. |
| V8 | PASS | Paid amount 100 memblokir void, status tetap Issued. |
| V9 | PASS | Tarif efektif baru 12% tidak mengganti snapshot 11% dan PPN tetap Rp436.000. |
| V10 | PASS | Kedua rate null, pajak nol, grand total/amount due Rp1.000.000. |
| V11 | LEMAH | Harga/diskon/pajak dan void SJ terkunci. Setelah void invoice, harga dan void SJ berhasil. Pembukaan kembali kunci diskon belum diperiksa. |
| V12 | PASS | B 3→5 memberi subtotal PO Rp11.666.665. Setelah invoice gabungan SJ3/SJ4, qty B 5 dan total diskon tepat Rp100.001. |
| V13 | PASS | PO Voided menolak create/issue, draft tetap tanpa nomor, form HTTP redirect. |
| V14 | LEMAH | Model sebelum/sesudah due dan filter ID lulus. Assertion HTML belum mengisolasi badge. |
| A1 | LEMAH | Sales/management readonly dan PPIC/tanpa hak 403 pada semua route. Finance berhasil create/issue/void di A1/V1, edit dan delete sukses belum dicakup. |
| M1 | PASS | JSON 422/render ulang untuk array header/ID, error form untuk SJ asing dan ID tak ada, serta void reason array 422 dan status tetap Issued. |
| B1–B3 | SKIP | Narto memeriksa browser. |

## Eksplorasi MySQL

| Percobaan | Hasil |
|---|---|
| Enam permutasi issue SJ1–SJ3 × tiga putaran void dua invoice dan tagih ulang dalam urutan terbalik | Pada masing-masing dari 24 titik setelah semua SJ tertagih, subtotal aktif Rp10.999.999, diskon aktif Rp100.001, dan semua share dalam rentang. |
| Void SJ/Invoice/PO dengan draft invoice yang masih menunjuk SJ | SJ tertagih dan PO dengan fulfillment ditolak. Void invoice membuka void SJ. Draft yang menunjuk SJ Voided ditolak saat issue tanpa nomor. PO tetap tidak bisa di-void sampai seluruh SJ Issued dibatalkan, lalu void berhasil. |
| Revisi harga B saat draft invoice masih terbuka, dengan diskon nominal tinggi | Issue menghitung ulang subtotal draft dari Rp6.999.999 ke Rp6.000.003. Dengan diskon PO Rp10.000.000 dan share lama Rp3.636.364, kebutuhan invoice terakhir Rp6.363.636 dibatasi ke Rp6.000.003. Total share aktif Rp9.636.367, selisih Rp363.633. Pengecualian clamp dalam kontrak berlaku, tetapi selisihnya bisa material saat revisi harga. Dicatat sebagai batas aturan. |

## Output

- `DB_DATABASE=acm_o2c_test_wardoyo php artisan test --parallel --compact` exit 0, 747 test lulus, 3.115 assertion, 48.407 ms.
- `vendor/bin/pint --test` exit 0, passed. `npm run build` exit 0, 363 ms.
- `migrate:fresh --seed` dan percobaan Tinker pada `acm_o2c_qa` selesai. Percobaan pertama harness bentrok dengan helper Pest sebelum menjalankan action, lalu percobaan ulang menghasilkan data di atas. `DROP DATABASE acm_o2c_qa` exit 0, schema tersisa 0.
