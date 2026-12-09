---
name: o2c-transaction-document
description: Pola baku dokumen transaksi O2C di project ini (Quotation, Purchase Order, Surat Jalan/Delivery, Invoice, Payment/Kwitansi). Pakai skill ini setiap kali membuat atau mengubah dokumen transaksi, termasuk tabel header + item, status dan transisinya, penerbitan (issue) dan penomoran, snapshot harga/BOM/pajak/klien, perhitungan total, void berantai, event antar domain, pengecekan sisa qty atau sisa tagihan, audit trail, policy, dan UI form/detail dokumen. Pakai juga saat diminta "bikin modul quotation/PO/SJ/invoice/pembayaran", "tambah status", "void", "konversi QT ke PO", atau "hitung total dokumen", walaupun nama skill ini tidak disebut.
---

# Dokumen Transaksi O2C

Lima dokumen di project ini memakai satu pola yang sama. Ikuti pola ini supaya hasil kerja developer konsisten, laporan bisa dibangun di atasnya, dan QA tidak menemukan variasi.

| Domain | Dokumen | Kode nomor | Parent | Permission |
|---|---|---|---|---|
| `Quotation` | Quotation | `QT` | — | `quotation.*` |
| `PurchaseOrder` | Purchase Order (+ versi revisi) | `PO` | Quotation (opsional) | `purchase_order.*` |
| `Delivery` | Surat Jalan | `SJ` | PO | `delivery.*` |
| `Invoice` | Invoice | `INV` | satu atau lebih SJ dari PO yang sama | `invoice.*` |
| `Payment` | Pembayaran + Kwitansi | `KW` (saat Verified) | Invoice | `payment.*` |

Selalu pakai skill ini bersama `domain-modular` (lokasi file), `daisyui-blade` (UI), dan `testing-best-practices`. Keputusan produk yang mengikat ada di kolom Keputusan `docs/prd-review.md`. Kontrak tiap fase ada di `docs/qa/fase-N-kontrak.md`. Kalau kontrak fase berbeda dari skill ini, **kontrak fase yang berlaku**.

## 1. Skema tabel

**Header** (`quotations`, `purchase_orders`, `deliveries`, `invoices`, `payments`):

| Kolom | Tipe | Catatan |
|---|---|---|
| `number` | string, nullable, unique | Diisi saat issue. Draft belum punya nomor. |
| `document_date` | date | Menentukan bulan penomoran dan tarif pajak. |
| `status` | string | Cast ke enum status domain. |
| `customer_id` | FK `restrictOnDelete()` | |
| `customer_snapshot` | json | Nama, alamat kirim/tagih, NPWP, dan PIC saat issue. Dokumen cetak memakai snapshot ini, bukan data master. |
| kolom total | `unsignedBigInteger` | `subtotal`, `discount_amount`, `tax_base`, `vat_amount`, `income_tax23_amount`, `grand_total`, `amount_due`. Rupiah utuh. |
| `discount_type`, `discount_value` | nullable | Sesuai `DiscountType`. |
| `vat_rate`, `income_tax23_rate` | decimal(5,2), nullable | null berarti checkbox tidak dicentang. Di-snapshot saat issue. |
| `notes` | text, nullable | |
| `created_by`, `issued_by`, `voided_by` | FK users, nullable | |
| `issued_at`, `voided_at` | timestamp, nullable | |
| `void_reason` | text, nullable | |

Tidak semua dokumen memakai semua kolom. SJ tidak punya kolom uang. Payment tidak punya item. Index wajib dibuat sejak migration pertama: `(status, document_date)`, `customer_id`, dan FK ke parent.

**Item** (`{doc}_items`):
- `product_id` dengan `restrictOnDelete()`;
- snapshot `product_code`, `product_name`, `unit_price`;
- `quantity` (`unsignedInteger`, karena unit trolley utuh);
- `line_subtotal`;
- FK ke item parent kalau dokumennya turunan, misalnya `purchase_order_item_id` di `delivery_items`.

**Uang dan pajak:**
- Semua perhitungan lewat `App\Domains\Shared\Support\DocumentCalculator` dan `Rupiah`. Jangan pakai float, jangan hitung di Blade, dan jangan percaya total yang dikirim dari browser.
- Total selalu dihitung ulang di server setiap draft disimpan dan saat issue.
- Tarif pajak diambil lewat `FindEffectiveTaxRate::handle(TaxType, document_date)`, lalu di-snapshot ke kolom rate saat issue.

## 2. Status

- Setiap domain punya enum status yang meng-implement `App\Domains\Shared\Contracts\HasStatusBadge` (`label()` lewat `__()` dan `badgeClass()`).
- Transisi yang sah didefinisikan **di enum**:

```php
public function canTransitionTo(self $next): bool
```

- Action wajib menolak transisi yang tidak sah dengan exception domain `InvalidStatusTransition`, pesannya lewat `__()`.
- **Hanya Draft yang bisa diedit.** Setelah issue, perubahan dilakukan lewat action khusus: revisi PO, void, atau pencatatan pembayaran.
- Status turunan (misalnya PO Partially/Fully Delivered, Invoice Partially Paid/Closed) **tidak diset manual**. Status itu dihitung ulang dari data anak (lihat §4).

## 3. Action lifecycle

Satu use case = satu action (`handle()`), dan setiap action berjalan di dalam `DB::transaction`.

| Action | Isi |
|---|---|
| `Create{Doc}Draft` / `Update{Doc}Draft` | Validasi aturan domain dan hitung ulang total. |
| `Issue{Doc}` | 1. Lock baris (`lockForUpdate`). 2. Pastikan status Draft. 3. Isi snapshot klien, produk, dan tarif. 4. Hitung total final. 5. Ambil nomor lewat `GenerateDocumentNumber::handle(DocumentType, document_date)`. 6. Set status, `issued_at`, `issued_by`. 7. Dispatch event. |
| `Void{Doc}` | Butuh permission `{modul}.approve` dan alasan. Ditolak kalau masih punya turunan aktif. Mengisi `voided_*` dan dispatch event. Nomor yang di-void tidak dipakai ulang. |
| Aksi khusus | `ConvertQuotationToPurchaseOrder`, `RevisePurchaseOrder`, `RecordPayment`, `VerifyPayment`, dan seterusnya, sesuai kontrak fase. |

**Pengecekan sisa (qty atau tagihan) selalu di bawah lock baris parent**, misalnya `PurchaseOrder::lockForUpdate()` saat membuat SJ dan `Invoice::lockForUpdate()` saat memverifikasi pembayaran. Tanpa lock, dua user bisa mengirim melebihi sisa.

## 4. Antar domain

- **Membaca** model domain lain boleh, misalnya Delivery membaca item PO untuk menghitung sisa qty.
- **Mengubah** data domain lain wajib lewat event. Domain pemilik event men-dispatch event, lalu listener di domain target memanggil action domain target.
- Event meng-implement `ShouldDispatchAfterCommit`, supaya listener tidak jalan kalau transaksi gagal.
- Listener tidak melakukan inkremen. Listener memanggil action **refresh yang idempotent**, yang menghitung ulang status dari data anak yang aktif (tidak di-void). Contoh: `RefreshPurchaseOrderFulfillment::handle($purchaseOrder)` menjumlahkan qty dari seluruh SJ aktif. Dengan cara ini void, issue ulang, dan event ganda tetap menghasilkan status yang benar.

```
QuotationApproved      → (PurchaseOrder) siap dikonversi
DeliveryIssued/Voided  → (PurchaseOrder) RefreshPurchaseOrderFulfillment
InvoiceIssued/Voided   → (Delivery)      RefreshDeliveryBillingStatus
PaymentVerified/Voided → (Invoice)       RefreshInvoicePaymentStatus → InvoiceClosed/Reopened
InvoiceClosed/Reopened → (PurchaseOrder) RefreshPurchaseOrderClosing
```

## 5. Audit, otorisasi, dan bahasa

- Header memakai trait `LogsAuditTrail` (Shared). Issue, void, dan perubahan status dicatat dengan deskripsi berbahasa Inggris.
- Policy domain dibangun dari `$user->can('{modul}.{aksi}')`:

| Aksi | Permission |
|---|---|
| Lihat | `read` |
| Buat dan edit draft | `create` / `update` |
| Issue | `update` |
| Void dan persetujuan bisnis (misalnya menandai QT Approved, memverifikasi pembayaran) | `approve` |
| Cetak | `print` |

- Kode berbahasa Inggris. Teks UI lewat `__()`, dengan terjemahan di `app/Domains/{Domain}/lang/id.json` (lihat `docs/team.md`).

## 6. UI

- **Index:** filter status, rentang tanggal, klien, dan pencarian nomor; pagination 15; badge status lewat `<x-ui.status-badge :status="...">`.
- **Form draft:**
  - header dan baris item dinamis memakai vanilla JS kecil (pola editor BOM Fase 2);
  - checkbox Diskon/PPN/PPh 23;
  - preview total dihitung server-side lewat submit, atau dihitung di JS hanya sebagai tampilan; nilai yang disimpan tetap hasil server.
- **Detail:**
  - header, item, total, dan riwayat status/audit;
  - tombol aksi hanya tampil kalau transisi sah **dan** user punya hak;
  - void lewat `ui.confirm-modal` dengan field alasan.
- Dokumen yang sudah issue ditampilkan read-only.

## 7. Test wajib per dokumen

1. Transisi sah dan tidak sah (dataset dari enum).
2. Issue mengisi nomor dengan format benar dan mengisi snapshot. Snapshot tidak berubah walaupun master data berubah setelahnya.
3. Total sesuai `DocumentCalculator`, termasuk kombinasi checkbox pajak/diskon. Total yang dikirim dari request diabaikan.
4. Pengecekan sisa qty/tagihan: melebihi sisa ditolak, dan pas di batas diterima.
5. Void:
   - ditolak kalau masih ada turunan aktif;
   - menyimpan alasan;
   - nomor tidak dipakai ulang;
   - status parent dihitung ulang lewat event.
6. Event dan listener: status turunan benar setelah issue, void, dan issue ulang.
7. Otorisasi per role lewat HTTP, termasuk request yang dimanipulasi.
8. Audit log tercatat untuk issue, void, dan perubahan status.

## MySQL: nama index

MySQL menolak nama index atau unique **lebih dari 64 karakter**; SQLite tidak. Index komposit di tabel bernama panjang wajib diberi nama eksplisit, misalnya `$table->unique(['delivery_note_id', 'purchase_order_item_id'], 'dn_item_unique')`. Test selalu dijalankan di MySQL.
