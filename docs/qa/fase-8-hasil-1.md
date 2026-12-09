Verdict: FAIL

# QA Fase 8 — Cetak

Wardoyo (t11). Worktree `phase-8-printing`, HEAD `86582f5`. **0 blocker / 1 major / 2 minor.**

| # | Severity | Lokasi | Temuan |
|---|---|---|---|
| 1 | Major | `app/Domains/Payment/Print/BuildReceiptPrintData.php:37` | Kwitansi salah menyatakan pelunasan ketika urutan verifikasi berbeda dari urutan pencatatan. Invoice Rp1.110.000: catat Pending A Rp444.000 lalu B Rp666.000, verifikasi B lalu A. Setelah keduanya Verified, presenter mencetak B (KW 001) sebagai pembayaran ke-2/pelunasan dan A (KW 002) sebagai pembayaran ke-1/sebagian. B seharusnya sebagian dan A pelunasan. Kedua mode memakai data yang salah karena presenter mengurutkan berdasarkan ID pencatatan. |
| 2 | Minor | `resources/views/payment/receipt-a4.blade.php:14`, `receipt-dot-matrix.blade.php:14` | Kedua mode mencetak “pembayaran pembayaran sebagian”. Label statis “pembayaran” bertumpuk dengan terjemahan `partial payment`. |
| 3 | Minor | `tests/Feature/Invoice/InvoicePrintTest.php:101` dan test cetak lain | Dataset bernama PartiallyPaid/Closed hanya memakai Issued/Closed. Test pelunasan kwitansi hanya memverifikasi sesuai urutan pencatatan. Cek invoice Rp0 juga belum memastikan ketidakhadiran baris pajak sesuai nama test. |

| ID | Hasil | Bukti |
|---|---|---|
| C1 | FAIL sebagian | Teks PDF dan HTML SJ menunjukkan tiga tanda tangan dengan nama/tanggal dan tanpa harga. Invoice berisi pajak, jumlah bayar, terbilang, dan rekening QA. Kwitansi memuat INV/PO dan terbilang, tetapi label/status memiliki temuan #1–2. |
| C2 | PASS | Angka presenter cocok dengan DB. PDF A4 yang diekstrak dan HTML memuat subtotal 4.000.000, diskon 36.364, DPP 3.963.636, PPN 436.000 (11%), total 4.399.636, PPh 79.273 (2%), dan jumlah bayar 4.320.363. Nomor INV dan PO membungkus ke dua baris di PDF. |
| C3 | PASS pada kode dan suite | Policy mencakup daftar status kontrak, tombol memakai policy, suite menolak Draft/Pending/Rejected dan menguji DIBATALKAN beserta alasan. PartiallyPaid belum dijalankan oleh dataset yang dimaksud. |
| C4 | PASS | Suite dan RoleSeeder cocok: PPIC untuk SJ, finance untuk invoice/kwitansi, super-admin semua, role lain ditolak sesuai matriks. |
| C5 | PASS | Suite memeriksa fallback HTML dari mode invalid dan array pada tiga dokumen. Respons A4 yang dihasilkan bertipe PDF inline, termasuk `SJ-ACM-2026-12-001.pdf`. |
| C6 | PASS pada inspeksi | Satu file CSS memuat ukuran 9,5 × 5,5 inci pada variabel serta literal `@page` sesuai pengecualian kompatibilitas. Monospace, tanpa background, thead berulang, baris tidak terpotong, toolbar tersembunyi saat print. |
| T1 | LEMAH | Celah test dicatat pada temuan #3. Respons PDF pada suite memeriksa header/magic bytes dan konten template secara terpisah. QA melengkapi dengan ekstraksi teks PDF aktual. |
| Browser/printer | SKIP | Sesuai arahan. |

- Dari worktree: suite MySQL `acm_o2c_test_wardoyo` exit 0, 931 test dan 3.784 assertion. Pint exit 0. Build exit 0 dalam 532 ms setelah izin tulis cache Vite.
- Migrasi, seed, Tinker, dan pembuatan sampel dari `acm_o2c_qa` selesai. DROP exit 0 dan jumlah schema QA tersisa 0.
