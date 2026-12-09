# Kontrak Fase 5 — Surat Jalan (Delivery)

Ditetapkan oleh Narto (PM sekaligus lead architect), 2026-12-09.

**Acuan:**
- PRD §4 Tahap 3 dan §6 (audit, integritas);
- keputusan #1 (header + item) dan #10 (void);
- skill `o2c-transaction-document`;
- kontrak Fase 4 (kolom `delivered_quantity` dan `delivery_status` di PO, aturan revisi dan void PO).

**Developer:** Sunyotok, full-stack. Domain: `app/Domains/Delivery`.

## Tabel

### `delivery_notes`

Kolom header standar dari skill (`number`, `document_date`, `status`, `customer_id`, `customer_snapshot`, `notes`, `voided_*`, `issued_*`), ditambah:

| Kolom | Tipe | Keterangan |
|---|---|---|
| `purchase_order_id` | FK, restrict | Wajib. |
| `shipping_address` | text | Diisi dari alamat kirim klien saat draft dibuat, boleh diedit di draft, dan menjadi snapshot saat issue. |
| `vehicle_number`, `driver_name`, `recipient_name` | string, nullable | |
| `invoice_status` | enum `InvoiceStatus` | `Uninvoiced` (default) atau `Invoiced`. **Dimiliki domain Delivery**, diisi oleh refresh di Fase 6. |

SJ **tidak memuat harga**. Harga diambil Invoice dari item PO di Fase 6.

### `delivery_note_items`

| Kolom | Tipe | Keterangan |
|---|---|---|
| `delivery_note_id` | FK, cascade | |
| `purchase_order_item_id` | FK, restrict | |
| `product_id` | FK, restrict | |
| `product_code`, `product_name`, `unit` | snapshot | Dari item PO. |
| `quantity` | unsignedInteger > 0 | |
| `notes` | nullable | |

Kombinasi SJ dan `purchase_order_item_id` unik.

## Status

Enum `DeliveryNoteStatus`: `Draft`, `Issued`, `Voided`.

| Dari | Ke | Action | Permission |
|---|---|---|---|
| — | Draft | `CreateDeliveryNoteDraft` (dari PO **Issued**) | `delivery.create` |
| Draft | (edit atau hapus) | `UpdateDeliveryNoteDraft` / `DeleteDeliveryNoteDraft` | `update` / `delete` |
| Draft | Issued | `IssueDeliveryNote`: nomor `SJ-ACM/YYYY/MM/XXX`, snapshot klien dan alamat | `delivery.update` |
| Issued | Voided | `VoidDeliveryNote` (alasan wajib; ditolak kalau `invoice_status = Invoiced`) | `delivery.approve` |

## Sisa qty dan konkurensi (inti fase ini)

- **Sumber kebenaran:** jumlah `quantity` dari item SJ **Issued** per `purchase_order_item_id`. Draft tidak mengurangi sisa.
- `remaining = item PO.quantity − Σ quantity SJ Issued`.
- **Issue:**
  1. Lock baris PO (`lockForUpdate`), lalu baca ulang PO.
  2. Pastikan status PO masih `Issued`.
  3. Pastikan setiap item SJ masih mengacu ke item PO yang ada.
  4. Pastikan qty ≤ sisa yang dihitung **di dalam lock**. Kalau gagal, error validasi per baris, dan nomor tidak terpakai.
- **Simpan draft** juga memvalidasi qty ≤ sisa saat itu, tapi hanya sebagai bantuan UX. Pengecekan yang menentukan ada saat issue.
- **Revisi dan void PO** juga lock baris PO yang sama (sudah dilakukan di Fase 4), jadi semua jalur berurutan.
- Minimal satu baris dengan qty > 0. Baris dengan qty 0 dibuang saat simpan.

## Update ke PO (keputusan arsitektur)

`delivered_quantity` harus konsisten dengan pengecekan revisi PO yang memakai lock yang sama. Karena itu:

- Delivery men-dispatch event **`DeliveredQuantitiesChanged`** (`purchase_order_id`, `array<purchase_order_item_id, int>` berisi **total absolut** terkirim per item, termasuk 0).
- Event ini dipicu di dalam transaksi Issue dan Void, **sesudah** perubahan SJ disimpan dan **masih di dalam lock PO**.
- Event ini **sengaja tidak** memakai `ShouldDispatchAfterCommit`. Listener sinkron di domain PO (`RefreshPurchaseOrderDelivery`):
  - menulis nilai absolut ke `delivered_quantity`;
  - menghitung ulang `delivery_status`:
    - semua 0 → `NotDelivered`;
    - semua item terkirim ≥ qty → `FullyDelivered`;
    - selain itu → `PartiallyDelivered`;
  - idempotent: kalau nilainya sama, tidak ada perubahan;
  - mencatat audit di PO hanya kalau `delivery_status` berubah.
- Kalau listener gagal, seluruh transaksi SJ ikut rollback.
- Ini pengecualian dari pola *after commit* di skill. Alasannya, nilai absolut yang dihitung di dalam lock tidak bisa tertukar urutannya. Catat alasannya di PHPDoc event.
- Domain PO **tidak** membaca tabel Delivery.
- Domain Delivery boleh **membaca** model PO (dan lock barisnya), tetapi tidak boleh menulis ke tabel PO.

## UI

**Index SJ:**
- filter status, `invoice_status`, tanggal, klien, nomor PO, dan nomor SJ;
- query string `purchase_order_id` untuk menyaring SJ milik satu PO.

**Detail PO** (view PO, tidak membaca tabel Delivery):
- tombol "Buat Surat Jalan" (`delivery.create`; hanya untuk PO `Issued` yang masih punya sisa, dilihat dari `delivered_quantity`);
- link "Lihat Surat Jalan" ke index SJ dengan filter PO;
- tabel item PO menampilkan kolom terkirim dan sisa.

Route pembuatan SJ: `purchase-orders/{purchaseOrder}/delivery-notes/create`, milik domain Delivery.

**Form SJ:**
- header: tanggal, alamat kirim, kendaraan, sopir, penerima, catatan;
- tabel item PO berisi produk, dipesan, terkirim, sisa, dan **qty kirim** (default = sisa, bisa diubah ke 0 sampai sisa).

**Detail SJ:**
- header, item, PO (link), status, dan `invoice_status`;
- tombol aksi mengikuti status dan permission, termasuk void dengan alasan (pakai partial modal alasan yang sudah ada).

Teks terjemahan di `app/Domains/Delivery/lang/id.json`. Sidebar: link Surat Jalan.

## Test tambahan di luar 8 butir skill

- Parsial: PO 100 → SJ 40 → sisa 60, status `PartiallyDelivered` → SJ 60 → `FullyDelivered` → SJ ketiga ditolak.
- Melebihi sisa: SJ dengan qty sisa + 1 ditolak saat issue.
- Dua draft untuk sisa yang sama: draft pertama issue sukses, draft kedua ditolak saat issue, dan nomor tidak terpakai.
- Void SJ: sisa kembali, `delivery_status` turun dengan benar, dan void SJ dengan `invoice_status = Invoiced` (diisi lewat factory) ditolak.
- PO tidak `Issued` (Draft, Voided, Closed) → tidak bisa membuat atau menerbitkan SJ.
- Integrasi Fase 4:
  - revisi PO qty < terkirim ditolak (sekarang dengan SJ sungguhan);
  - void PO yang punya SJ Issued ditolak;
  - draft SJ yang mengacu ke item PO yang sudah dihapus lewat revisi → issue ditolak.
- Listener idempotent: event dengan nilai yang sama dua kali tidak mengubah apa pun dan tidak menambah audit.
- Kegagalan listener (dipaksa di test) membuat issue SJ rollback, dan nomor tidak terpakai.
- Test dijalankan di MySQL: `DB_DATABASE=acm_o2c_test_sunyotok ... --parallel`.

## Di luar cakupan Fase 5

- Invoice dan pengisian `invoice_status` (Fase 6).
- Closed (Fase 7).
- Cetak dot matrix (Fase 8).
- Retur (di luar cakupan v1.1).

## Deviasi yang disetujui (review parsial)

1. `delivery_note_items.purchase_order_item_id` dibuat **nullable + nullOnDelete**, bukan restrict. Revisi PO yang menghapus item yang dirujuk draft SJ tetap sukses, lalu issue SJ tersebut ditolak. Item yang punya SJ Issued tetap tidak bisa dihapus, karena `delivered_quantity` > 0.
2. Item SJ tidak punya kolom `unit`, karena produk tidak punya satuan. Cetakan di Fase 8 memakai label tetap.
3. Nama index unik dipendekkan supaya tidak melebihi batas 64 karakter MySQL.
4. SJ untuk PO yang kliennya sudah nonaktif tetap boleh diterbitkan.
