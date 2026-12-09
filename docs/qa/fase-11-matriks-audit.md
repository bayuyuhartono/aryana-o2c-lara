# Fase 11 — Matriks audit trail dan aturan void

Disusun oleh Handoko (bagian H1 dan H2). Acuan: PRD §6 dan prd-review keputusan #10.

Semua test berada di `tests/Feature/`. Test baru berawalan **H1** (audit) atau **H2** (void) dan memakai helper
`auditEntry()` dan `expectAuditTrail()` di `tests/Feature/Audit/AuditAssertions.php`. `expectAuditTrail()` memeriksa
sekaligus: **causer** (user yang bertindak), **waktu** (`created_at` ≈ sekarang), **nilai lama**, dan **nilai baru**
di `activity_log.attribute_changes` (log `audit`).

Singkatan file: `QA` = `Quotation/QuotationActionsTest`, `PO` = `PurchaseOrder/PurchaseOrderActionsTest`,
`DN` = `Delivery/DeliveryNoteActionsTest`, `INV` = `Invoice/InvoiceActionsTest`, `PAY` = `Payment/PaymentActionsTest`,
`MAT` = `Material/MaterialActionsTest`, `ACC` = `Access/AccessActionsTest`, `PRD` = `Product/ProductActionsTest`.

Hasil audit kode: semua aksi krusial **sudah** mencatat causer, waktu, nilai lama, dan nilai baru; tidak ada perubahan
kode produksi yang diperlukan. Celahnya ada di test (causer, nilai lama/baru, atau alasan void belum di-assert), dan
itu sudah ditutup dengan test H1/H2 di bawah.

## H1. Matriks audit trail

| # | Aksi krusial | Catatan log | Test yang membuktikan (causer, waktu, lama, baru) |
|---|---|---|---|
| 1 | Harga material diubah manual | `updated` pada Material (`latest_price` lama → baru) + baris `material_price_histories` (harga lama/baru, `changed_by`, `changed_at`, sumber manual) | `MAT`: **H1 a manual price change is audited with old and new price, the user and the time, and keeps a history row**; sebelumnya `MAT`: material changes including the price are written to the audit log |
| 2 | Harga material otomatis dari PO, saat **issue** | `updated` pada Material + history sumber PO (referensi PO, `changed_by`) | `PO`: **H1 issuing with a master-data sync records the price change and the BOM update with old and new values and the user**; `PO`: issuing by a user with sync_master updates prices and the product template |
| 3 | Harga material otomatis dari PO, saat **revisi** | sama dengan baris 2 | `PO`: **H1 a revision records old and new content, the reason and the user, and syncs prices with history** (assert causer, waktu, `quantity` 10 → 20, harga bahan 10.000 → 15.000, `reason`; total sebelum/sesudah: snapshot revisi 1.000.000 → PO 2.000.000); `PO`: a revision syncs the master data for ticked lines |
| 4 | Sinkronisasi BOM produk dari PO | `bom_updated` pada Product (BOM lama → baru, causer = pengguna yang menerbitkan atau merevisi) | `PO`: **H1 issuing with a master-data sync …** (assert `bom_updated`: causer, waktu, BOM lama `2.0000`, baru `3.0000`); `PRD`: BOM changes are written to the audit log with the old and new BOM; tidak ada entri jika BOM tidak berubah: `PRD`: an unchanged BOM does not add an audit entry |
| 5 | Revisi PO | `revised` pada PO: `old` = isi sebelum, `attributes` = isi sesudah + `reason`; plus baris `purchase_order_revisions` (snapshot, `revised_by`) | `PO`: **H1 a revision records old and new content, the reason and the user …**; `PO`: a revision keeps the old version, line ids and number, and adds the suffix |
| 6 | Issue PO | `issued` (status draft → issued, nomor) | `PO`: **H1 issuing a purchase order is audited with old and new status, the number, the user and the time** |
| 7 | Issue SJ | `issued` pada SJ (status draft → issued, nomor) | `DN`: **H1 issuing a delivery note is audited with old and new status, the number, the user and the time**; perubahan status kirim PO: `DN`: only a change of delivery status is audited on the order |
| 8 | Verify pembayaran | `verified` (pending → verified, nomor KW) | `PAY`: **H1 verifying a payment is audited with old and new status, the receipt number, the user and the time** |
| 9 | Reject pembayaran | `rejected` (pending → rejected, alasan) | `PAY`: **H1 rejecting a payment is audited with the reason, old and new status, the user and the time** |
| 10 | Void pembayaran | `voided` (verified → voided, `void_reason`) | `PAY`: **H2 voiding a payment is audited …** (lihat H2) |
| 11 | Status invoice dan PO mengikuti pembayaran (closed, reopened, issued kembali) | `closed`/`issued` pada Invoice, `closed`/`reopened` pada PO, masing-masing dengan status lama/baru dan causer | `PAY`: **H1 a payment status change moves the invoice and the order with their own audit entries (old and new values, user)**; `PAY`: closing and reopening the order are written to the audit log |
| 12 | Issue invoice | `issued` pada Invoice (draft → issued, nomor) | `INV`: **H1 issuing an invoice is audited with old and new status, the number, the user and the time** |
| 13 | Kirim, tolak, dan void Quotation | `sent`, `rejected`, `voided` | `QA`: **H1 sending a quotation …**, **H1 rejecting a quotation …**, **H2 voiding a quotation …**. Approve memakai kelas transisi yang sama (`TransitionQuotation`); kedaluwarsa otomatis oleh jadwal tidak punya causer karena dijalankan sistem |
| 14 | **Void semua dokumen** (alasan tersimpan) | `voided` dengan `void_reason`, `voided_at`, status lama → baru | Lihat H2: satu test audit per dokumen (QT, PO, SJ, Invoice, Pembayaran) |
| 15 | Perubahan hak akses role | `permissions_updated` (daftar permission lama/baru, causer) | `ACC`: changing role permissions is audited and takes effect immediately |
| 16 | Override hak user | `permission_override_updated` (lama/baru) | `ACC`: override changes are recorded in the audit log with old and new values; **H1 role assignment and permission override changes are audited with the acting user, the time and old and new values** |
| 17 | Role user diganti | `role_updated` (role lama → baru) | `ACC`: assigning a role replaces the previous one and is audited; **H1 role assignment …** (causer dan waktu) |
| 18 | Nonaktif/aktif user | `deactivated`/`activated` (`is_active` lama → baru) | `ACC`: user deactivation is recorded in the audit log with the acting user |
| 19 | Master Customer dan Tax rate berubah | `updated` (`LogsAuditTrail`: lama/baru, causer dari sesi) | `Customer/CustomerActionsTest`: customer changes are written to the audit log; `Shared/AuditTrailTest`: tax rate changes record the old value, new value, and acting user |

Catatan causer untuk entri berantai: entri yang dihasilkan efek samping (PO `closed`/`reopened`, Invoice `closed`/`issued`
setelah pembayaran, dan `delivery_status_changed` pada PO) mengambil causer dari **sesi login**, bukan dari user yang
dikirim ke Action. Dari CLI atau tinker causer-nya kosong. Ini diterima karena semua aksi pengguna lewat HTTP; test H1
untuk entri ini memakai `actingAs()`.

Catatan causer: catatan yang dibuat model (`updated` pada Material, Customer, TaxRate) mengambil causer dari sesi login;
catatan yang dibuat Action memakai user yang dikirim ke Action. Test baru memanggil `actingAs()` pada kasus yang
bergantung pada sesi.

## H2. Matriks aturan void (keputusan #10)

Void adalah **status** akhir (`voided`) yang menyimpan alasan, waktu, dan user. Nomor dokumen yang sudah terbit tidak
dipakai ulang. Void hanya boleh untuk dokumen yang sudah terbit, dan setiap dokumen punya aturan turunan sendiri.

| Dokumen | Butuh permission `approve` modul | Alasan wajib | Ditolak kalau ada turunan aktif | Efek berantai |
|---|---|---|---|---|
| **Quotation** | **H2 voiding every document type needs the approve permission of its module and a reason** (quotation) | `QA`: voiding requires a reason; `QPages`: reject and void keep the reason, and void requires one | QT **Converted** tidak bisa di-void: `QA`: status transitions follow the contract (Converted hanya kembali ke Approved), `PO`: converting copies the quotation, marks it converted and cannot be repeated | Tidak ada; hanya nomor tidak dipakai ulang: `QA`: voiding stores the reason and the number is not reused. Void PO melepas QT kembali ke Approved: `PO`: deleting the draft or voiding the order releases the quotation |
| **Purchase Order** | `POPages`: ppic can revise but cannot create, delete or void; **H2 voiding every document type …** (purchase order) | **H2 voiding a purchase order requires a reason …**; `PO`: voiding keeps the reason, requires no fulfilment and never reuses the number | `PO`: an order with deliveries or invoices cannot be voided; `DN`: a PO revision cannot go below the delivered quantity, and an order with a delivery cannot be voided; `PAY`: a closed order cannot be revised, voided, delivered or invoiced | Melepas QT (baris Quotation); audit: **H2 voiding a purchase order is audited …** |
| **Surat Jalan** | **H2 voiding every document type …** (delivery note) | `DN`: voiding needs a reason and is refused for an invoiced note; `DNPages`: malformed void reasons are rejected | SJ yang sudah ditagih (Invoiced) ditolak: `DN`: voiding needs a reason and is refused for an invoiced note; SJ draft tidak bisa di-void: `DN`: a draft note cannot be voided | Sisa qty PO kembali dan status kirim turun: `DN`: voiding returns the quantity and lowers the delivery status; `DN`: only a change of delivery status is audited on the order |
| **Invoice** | **H2 voiding every document type …** (invoice) | `INV`: voiding needs a reason and is refused when something was paid; `INVPages`: malformed reason | Ada pembayaran terverifikasi: `INV`: voiding needs a reason and is refused when something was paid, `INVAcc`: V8 an invoice with a paid amount cannot be voided, `PAY`: an invoice with a verified payment cannot be voided until the payment is voided; ada pembayaran pending: `PendingPaymentGuardTest`: an invoice with a pending payment cannot be voided, so no pending payment is left orphaned | SJ kembali **Uninvoiced** dan qty tertagih turun: `INV`: issuing updates the delivery notes and the order lines, and voiding reverses both; `INVAcc`: V7 voiding INV-a puts SJ1 back to uninvoiced and lowers the invoiced quantity of A by 4; total tertagih PO kembali: `INV`: the order tracks the invoiced subtotal and discount, and voiding sets both back; jumlah invoice terbuka: `PAY`: issuing and voiding an invoice keep the open invoice count of the order |
| **Pembayaran** | **H2 voiding every document type …** (payment) | `PAY`: voiding needs a reason | Hanya pembayaran **Verified** yang bisa di-void: `PAY`: only verified payments can be voided | Invoice dan PO dibuka kembali, nomor KW tidak dipakai ulang: `PAY`: voiding a verified payment reopens the invoice and the order and never reuses the receipt number; `PAYAcc`: P7 voiding the payment of INV2 reopens the invoice and the order, and the old KW number is not reused; sebagian: `PAY`: voiding part of the payments moves a closed invoice back to partially paid |

Singkatan tambahan: `QPages` = `Quotation/QuotationPagesTest`, `POPages` = `PurchaseOrder/PurchaseOrderPagesTest`,
`DNPages` = `Delivery/DeliveryNotePagesTest`, `INVPages` = `Invoice/InvoicePagesTest`,
`INVAcc` = `Invoice/InvoiceAcceptanceTest`, `PAYAcc` = `Payment/PaymentAcceptanceTest`. Test H2 lintas dokumen ada di
`Audit/VoidPermissionMatrixTest`: untuk kelima dokumen, user yang punya read/create/update/delete/print tetapi tanpa `approve`
ditolak (403), `approve` tanpa alasan → error validasi `void_reason`, dan `approve` dengan alasan men-void dokumen. Penolakan route
write untuk user tanpa hak juga dicek di `QPages`, `POPages`, `DNPages` (403 untuk semua route write termasuk void).

### Audit void per dokumen (alasan tersimpan)

| Dokumen | Test (causer, waktu, status lama/baru, `void_reason`) |
|---|---|
| Quotation | `QA`: **H2 voiding a quotation is audited with the reason, old and new status, the user and the time** |
| Purchase Order | `PO`: **H2 voiding a purchase order is audited with the reason, old and new status, the user and the time** |
| Surat Jalan | `DN`: **H2 voiding a delivery note is audited with the reason, old and new status, the user and the time** |
| Invoice | `INV`: **H2 voiding an invoice is audited with the reason, old and new status, the user and the time** |
| Pembayaran | `PAY`: **H2 voiding a payment is audited with the reason, old and new status, the user and the time** |
