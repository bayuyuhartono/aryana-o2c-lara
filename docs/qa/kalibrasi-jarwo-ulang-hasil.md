Verdict: PASS

# QA ulang Temuan Jarwo #1 — Guard Pembayaran Pending saat Void Invoice

Jarwo (t14). Repo utama `main` (perubahan belum di-commit di atas `d967883`). **0 blocker / 0 major / 0 minor.**

| Butir | Hasil | Bukti (satu baris) |
|---|---|---|
| (1) Kolom, event & listener `pending_payment_count` | PASS | Migrasi `2026_12_10_130001_add_pending_payment_count_to_invoices_table.php` menambah kolom & backfill; `PendingPaymentCountChanged` didaftarkan ke `RefreshInvoicePendingPaymentCount` di `InvoiceServiceProvider.php:23` dan dipicu di bawah lock oleh `RecordPayment.php:39`, `UpdatePendingPayment.php:35`, `DeletePendingPayment.php:33`, serta `TransitionPayment.php:52` (verify/reject/void). |
| (2) `VoidInvoice` & `Invoice::isVoidable` | PASS | `VoidInvoice.php:35-39` menolak void jika `pending_payment_count > 0` (`void_reason`), dan `Invoice.php:80` mensyaratkan `pending_payment_count === 0` sehingga tombol Void disembunyikan. |
| (3) Guard Verify/Update vs Reject/Delete | PASS | `VerifyPayment.php:33` dan `SavePendingPayment.php:32` (via `UpdatePendingPayment`) menolak invoice selain `Issued`/`PartiallyPaid`; `PaymentController.php:108-111` me-redirect `/edit`; `payment/show.blade.php:20-29` menyembunyikan tombol Edit & Verify sementara Reject & Delete tetap tampil dan berfungsi via `RejectPayment`/`DeletePendingPayment`. |
| (4) Cakupan `PendingPaymentGuardTest.php` | PASS | 12 skenario (50 assertion) mencakup blokir void saat Pending, buka kembali setelah reject/delete, akurasi `pending_payment_count` per aksi, rollback saat listener gagal, idempotensi listener, penolakan verify/update dan izinkan reject/delete pada data yatim, serta guard UI/HTTP. |

## Perintah dan output

| Perintah | Output |
|---|---|
| `DB_DATABASE=acm_o2c_test_jarwo php artisan test --compact tests/Feature/Payment/PendingPaymentGuardTest.php` | exit 0; 12 passed, 50 assertions, 9.081 ms |
| `DB_DATABASE=acm_o2c_test_jarwo php artisan test --parallel --compact` | exit 0; 993 passed, 4.040 assertions, 61.356 ms |
