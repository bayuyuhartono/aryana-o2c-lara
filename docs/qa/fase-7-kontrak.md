# Kontrak Fase 7 — Pembayaran, Closing & Kwitansi

Ditetapkan oleh Narto (PM sekaligus lead architect), 2026-12-09.

**Acuan:**
- PRD §4 Tahap 5 dan §6;
- keputusan #2 (status invoice), #5 (verifikasi pembayaran dan KW), #8 (nomor), dan #10 (void dari bawah ke atas);
- skill `o2c-transaction-document`;
- kontrak Fase 6 (`amount_due`, `paid_amount`, transisi status invoice) dan pola event di dalam lock dari Fase 5–6.

**Developer:** Sunyotok, full-stack. Domain: `app/Domains/Payment`.

## Tabel `payments`

Tanpa tabel item.

| Kolom | Tipe | Keterangan |
|---|---|---|
| `invoice_id` | FK, restrict | |
| `customer_id` | FK | Disalin dari invoice, untuk filter. |
| `payment_date` | date | |
| `amount` | unsignedBigInteger > 0 | Rupiah utuh. |
| `method` | enum `PaymentMethod` | `Transfer`, `Cash`, `Giro`. |
| `reference` | string, nullable | Nomor referensi bank atau giro. |
| `notes` | nullable | |
| `status` | enum `PaymentStatus` | `Pending`, `Verified`, `Rejected`, `Voided`. |
| `receipt_number` | string, nullable, unique | Nomor KW, diberikan saat Verified. |
| `verified_by`, `verified_at` | | |
| `rejected_by`, `rejected_at`, `rejection_reason` | | |
| `voided_by`, `voided_at`, `void_reason` | | |
| `created_by` | | |

## Status

| Dari | Ke | Action | Permission |
|---|---|---|---|
| — | Pending | `RecordPayment(Invoice, data)` | `payment.create` |
| Pending | (edit atau hapus) | `UpdatePendingPayment` / `DeletePendingPayment` | `update` / `delete` |
| Pending | Verified | `VerifyPayment`: nomor `KW-ACM/YYYY/MM/XXX` memakai tanggal **pembayaran** | `payment.approve` |
| Pending | Rejected | `RejectPayment` (alasan wajib) | `payment.approve` |
| Verified | Voided | `VoidPayment` (alasan wajib; nomor KW tidak dipakai ulang) | `payment.approve` |

Rejected dan Voided adalah status akhir.

## Batas nominal (keputusan #5: kelebihan bayar ditolak)

- **Saat input atau edit Pending:** `amount` ≤ `amount_due − Σ Verified − Σ Pending lain` milik invoice itu. Pending ikut dihitung supaya dua catatan tidak melebihi tagihan.
- **Saat verifikasi** (pengecekan yang menentukan, di dalam lock): `amount` ≤ `amount_due − Σ Verified`.
- Pembayaran hanya bisa dicatat untuk invoice **Issued** atau **PartiallyPaid**. Invoice Draft, Closed, atau Voided ditolak.

## Efek berantai (pola Fase 5–6, di dalam transaksi dan lock, nilai absolut)

Urutan lock: **PO → invoice → payment**. Verify dan Void me-lock baris PO milik invoice terlebih dahulu, karena efeknya bisa sampai ke PO.

1. Payment men-dispatch **`InvoicePaidAmountChanged`** (`invoice_id`, total `amount` Verified). Listener di domain Invoice menulis `paid_amount`, lalu menentukan status:
   - 0 → `Issued`;
   - 0 < paid < `amount_due` → `PartiallyPaid`;
   - paid = `amount_due` → `Closed`.

   Ini termasuk membuka kembali Closed → PartiallyPaid/Issued kalau pembayaran di-void. Audit dicatat kalau status berubah.
2. Setiap kali status invoice aktif PO berubah (issue, void, dan perubahan pembayaran), Invoice men-dispatch **`OpenInvoiceCountChanged`** (`purchase_order_id`, jumlah invoice Issued atau PartiallyPaid). Listener PO menulis kolom baru **`purchase_orders.open_invoice_count`** (default 0, milik PO). Issue dan Void invoice dari Fase 6 juga wajib memicu event ini.
3. **Closing PO** ditentukan oleh **`ResolvePurchaseOrderClosure`** di domain PO, yang hanya membaca kolom milik PO sendiri. PO `Closed` kalau:
   - `delivery_status = FullyDelivered`;
   - setiap item `invoiced_quantity = quantity`;
   - `open_invoice_count = 0`.

   Kalau salah satu tidak terpenuhi lagi, PO kembali `Issued`. Action ini dipanggil dari ketiga listener PO (delivery, invoiced, open invoice). Transisi Issued ↔ Closed dicatat di audit.
4. PO yang `Closed` tidak bisa direvisi atau di-void (sudah berlaku karena hanya Issued yang boleh), dan tidak bisa dibuatkan SJ atau invoice baru.

## Kwitansi

- Nomor KW muncul di detail pembayaran Verified. Tombol **cetak kwitansi** baru dibuat di Fase 8; di Fase 7 cukup ada placeholder yang nonaktif dengan tooltip "Tersedia di Fase cetak", atau tidak ditampilkan sama sekali.
- Siapkan helper **terbilang** rupiah di `app/Domains/Shared/Support` (misalnya `Terbilang::rupiah(int): string` → "satu juta dua ratus ribu rupiah"), lengkap dengan unit test, karena kwitansi Fase 8 membutuhkannya. Ini **pengecualian bahasa** yang disetujui: output terbilang memang teks Indonesia. Nama class, method, dan komentarnya tetap bahasa Inggris.

## UI

**Detail invoice** (tidak membaca tabel Payment):
- `paid_amount` dan sisa tagihan (`amount_due − paid_amount`);
- tombol "Catat Pembayaran" (`payment.create`, hanya untuk Issued atau PartiallyPaid);
- link "Lihat Pembayaran" ke index pembayaran dengan filter invoice.

Route pembuatan: `invoices/{invoice}/payments/create`, milik domain Payment.

**Index pembayaran:**
- filter status (default menampilkan semua; ada tab atau filter cepat **"Menunggu verifikasi"**), metode, tanggal, klien, invoice, dan nomor KW.

**Form:** tanggal, nominal (menampilkan batas maksimal), metode, referensi, catatan.

**Detail pembayaran:**
- data pembayaran, invoice (link), status, nomor KW, dan siapa yang memverifikasi atau menolak;
- tombol Verifikasi, Tolak (dengan alasan), dan Void (dengan alasan), mengikuti status dan permission.

Teks terjemahan di `app/Domains/Payment/lang/id.json`. Sidebar: Pembayaran.

## Test tambahan di luar 8 butir skill

- Cicilan: invoice Rp1.000.000 → bayar 400.000 (PartiallyPaid) → bayar 600.000 (Closed) → pembayaran ketiga ditolak.
- Kelebihan bayar ditolak saat input. Dua Pending yang totalnya melebihi sisa: Pending kedua ditolak saat input.
- Pengecekan saat verify: amount dipaksa melebihi sisa lewat factory → verify ditolak, nomor KW tidak terpakai.
- Rejected tidak mengurangi sisa dan tidak mendapat nomor KW.
- Void pembayaran Verified → invoice terbuka kembali (Closed → PartiallyPaid), PO terbuka kembali (Closed → Issued), dan nomor KW tidak dipakai ulang.
- Closing PO:
  - semua terkirim, semua tertagih, dan semua lunas → Closed;
  - masih ada sisa kirim → tetap Issued walaupun semua invoice lunas;
  - SJ belum tertagih → tetap Issued;
  - void invoice dari Fase 6 memicu `open_invoice_count`.
- Void invoice dengan pembayaran Verified ditolak (Fase 6); setelah pembayaran di-void, invoice boleh di-void.
- `Terbilang`: 0, 1, 11, 100, 1.000 ("seribu"), 1.000.000, 1.000.000.000, dan contoh campuran.
- Kegagalan listener membuat verify rollback.
- **Test penerimaan:** setiap skenario di brief `docs/qa/fase-7.md` punya test di `tests/Feature/Payment/PaymentAcceptanceTest.php`, dengan nama test berawalan ID skenario.
- Test dijalankan di MySQL.

## Di luar cakupan Fase 7

- Cetak kwitansi, SJ, dan invoice (Fase 8).
- Laporan Cash Collection dan AR (Fase 10).

## Deviasi yang disetujui (review parsial)

1. `PurchaseOrderStatus` sekarang mengizinkan Closed → Issued, untuk membuka kembali PO. Akibatnya `IssuePurchaseOrder` dan `IssueInvoice` wajib menolak secara eksplisit status selain Draft.
2. `RevisePurchaseOrder` juga memanggil `ResolvePurchaseOrderClosure`, misalnya kalau revisi menurunkan qty sampai PO terkirim penuh, tertagih penuh, dan lunas.
3. Void invoice PartiallyPaid atau Closed ditolak lewat transisi status. Pengecekan `paid_amount` > 0 tetap ada sebagai pengaman.
4. Pembayaran ke invoice Closed menghasilkan error di key `invoice` dan `amount`. Form menampilkan pesan dari key `invoice`.

## Koreksi setelah QA #1: invoice bernilai Rp0

Kasus: PO dengan diskon 100% menghasilkan invoice dengan `amount_due = 0`. Invoice seperti itu tidak bisa dilunasi, sehingga invoice dan PO tidak pernah Closed.

**Aturan:**
- Penentuan status invoice memeriksa **lunas lebih dulu**: kalau `paid_amount ≥ amount_due`, statusnya `Closed`. Akibatnya invoice dengan `amount_due = 0` langsung **Closed saat issue**, tanpa pembayaran. Pakai satu fungsi status yang sama di `IssueInvoice` dan di listener pembayaran.
- `IssueInvoice` untuk kasus ini mencatat status Closed di audit dan memicu `OpenInvoiceCountChanged` seperti biasa, jadi PO bisa tertutup.
- **Void** invoice Closed dengan `amount_due = 0` dan `paid_amount = 0` **diizinkan** (transisi Closed → Voided khusus untuk kondisi itu). Invoice Closed yang punya pembayaran tetap ditolak.
- "Catat Pembayaran" tidak ditampilkan untuk invoice seperti ini, karena statusnya sudah Closed.
