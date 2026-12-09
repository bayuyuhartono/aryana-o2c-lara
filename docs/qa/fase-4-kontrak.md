# Kontrak Fase 4 — Purchase Order

Ditetapkan oleh Narto (PM sekaligus lead architect), 2026-12-09.

**Acuan:**
- PRD §3.1, §3.3, §4 Tahap 2;
- keputusan #1, #3, #6, #7, dan #8;
- skill `o2c-transaction-document`;
- kontrak Fase 2 (`UpdateMaterialPrice`, `SyncProductBom`, `bomWithLatestPrices`) dan kontrak Fase 3, termasuk keputusan tambahannya (diskon nominal rupiah utuh, checkbox divalidasi boolean, timezone WIB).

**Developer:** Sunyotok, full-stack. Domain: `app/Domains/PurchaseOrder`.

## Tabel

### `purchase_orders`

Kolom header standar dari skill, ditambah:

| Kolom | Tipe | Keterangan |
|---|---|---|
| `quotation_id` | FK nullable, restrict | Satu Quotation paling banyak punya satu PO yang tidak di-void. Dijaga di action, karena PO yang di-void tetap menyimpan FK-nya. |
| `customer_po_number` | string, nullable | Nomor PO dari klien. |
| `payment_term_days`, `payment_terms_note` | | Sama seperti Quotation. |
| `apply_vat`, `apply_income_tax23` | | Sama seperti Quotation. |
| `revision` | unsignedSmallInteger, default 0 | |
| `delivery_status` | enum `DeliveryStatus` | `NotDelivered`, `PartiallyDelivered`, `FullyDelivered`. Default `NotDelivered`. Diisi ulang oleh Fase 5 lewat refresh. |
| `material_cost_total` | unsignedBigInteger | HPP total PO dari snapshot BOM, untuk laporan margin di Fase 10. |

- `number` menyimpan **nomor dasar** (`PO-ACM/YYYY/MM/XXX`) dan bersifat unik.
- Accessor `display_number` menghasilkan nomor dasar ditambah `-REV{n}` kalau `revision > 0`. Nomor revisi **tidak** memakai counter dokumen baru.

### `purchase_order_items`

- Kolom item standar dari skill.
- `quotation_item_id` nullable.
- `sync_bom_to_master` (bool): pilihan checkbox per item.
- `delivered_quantity` (unsignedInteger, default 0): **dimiliki domain PO**, diisi oleh refresh di Fase 5.
- `invoiced_quantity` (unsignedInteger, default 0): **dimiliki domain PO**, diisi oleh refresh di Fase 6.

ID item **stabil** sepanjang revisi (di-update di tempat, tidak dihapus lalu dibuat ulang), supaya `delivery_items.purchase_order_item_id` di Fase 5 tetap valid.

### `purchase_order_item_materials` (snapshot BOM per item)

| Kolom | Tipe | Keterangan |
|---|---|---|
| `purchase_order_item_id` | FK, cascade | |
| `material_id` | FK, restrict | |
| `material_code`, `material_name`, `unit` | snapshot | |
| `quantity_per_unit` | decimal(14,4) > 0 | |
| `unit_price` | unsignedBigInteger | Harga material saat itu. |
| `notes` | nullable | |

Kombinasi item dan material unik.

**HPP:**
- per item = `quantity` × Σ(`quantity_per_unit` × `unit_price`), dibulatkan per baris material lewat `Rupiah` (sama seperti estimasi HPP di Fase 2);
- `material_cost_total` = jumlah HPP semua item.

### `purchase_order_revisions`

| Kolom | Keterangan |
|---|---|
| `purchase_order_id` | |
| `revision` | Nomor versi yang **digantikan**. |
| `snapshot` | json: header, item, dan BOM versi lama secara lengkap. Kode tidak boleh bergantung pada urutan key. |
| `reason` | Wajib. |
| `revised_by`, `revised_at` | |

Versi lama hanya bisa dibaca, lewat halaman riwayat revisi.

## Status

Enum `PurchaseOrderStatus`: `Draft`, `Issued`, `Closed`, `Voided`.

| Dari | Ke | Action | Permission |
|---|---|---|---|
| — | Draft | `CreatePurchaseOrderDraft` (input langsung) atau `ConvertQuotationToPurchaseOrder` | `purchase_order.create` |
| Draft | (edit atau hapus) | `UpdatePurchaseOrderDraft` / `DeletePurchaseOrderDraft` | `update` / `delete` |
| Draft | Issued | `IssuePurchaseOrder`: nomor `PO`, snapshot klien/produk/tarif, sinkronisasi master (lihat di bawah) | `purchase_order.update` |
| Issued | Issued (revisi) | `RevisePurchaseOrder` | `purchase_order.update` |
| Issued | Voided | `VoidPurchaseOrder` (alasan wajib; ditolak kalau ada `delivered_quantity` > 0 atau `invoiced_quantity` > 0) | `purchase_order.approve` |
| Issued | Closed | Otomatis di Fase 7 | sistem |

- Klien dan produk nonaktif ditolak saat issue, seperti di Quotation.
- `valid_until` tidak berlaku untuk PO.

## Konversi dari Quotation dan status `Converted`

- `ConvertQuotationToPurchaseOrder`:
  - hanya untuk Quotation `Approved` yang belum punya PO aktif;
  - membuat **Draft** PO dengan menyalin klien, item (harga dari QT, `quotation_item_id`), diskon, flag pajak, dan termin;
  - BOM setiap item ditarik dari template produk lewat `Product::bomWithLatestPrices()`.
- **Status Quotation baru: `Converted`**, ditambahkan di Fase 4:
  - PO domain men-dispatch event `PurchaseOrderLinkedToQuotation` (saat draft hasil konversi dibuat) dan `PurchaseOrderUnlinkedFromQuotation` (saat draft itu dihapus atau PO-nya di-void);
  - listener di domain **Quotation** mengubah status `Approved` ↔ `Converted`;
  - Quotation `Converted` tidak bisa di-void, ditolak, atau di-expire.

  Dengan cara ini domain Quotation tidak perlu membaca tabel PO.
- Event memakai `ShouldDispatchAfterCommit`. Listener idempotent: kalau statusnya sudah sesuai, tidak ada yang dilakukan.

## BOM di PO dan sinkronisasi ke master (keputusan #7)

- **Draft:**
  - user dengan `purchase_order.update` boleh mengedit BOM per item: menambah atau menghapus material, mengubah takaran, dan mengubah harga satuan material;
  - material nonaktif tidak boleh **ditambahkan**, sama seperti aturan BOM produk di Fase 2.
- **Checkbox "Simpan perubahan material & harga ke Master Data"** per item:
  - hanya tampil dan hanya diterima dari user yang punya `material.sync_master`;
  - default **tercentang** untuk user itu;
  - untuk user lain, nilainya selalu `false` di server, termasuk kalau request dimanipulasi.
- **Sinkronisasi dijalankan saat Issue dan saat Revisi**, bukan saat simpan draft, supaya draft yang dibuang tidak mengubah master. Untuk setiap item dengan `sync_bom_to_master = true`:
  - harga material yang berbeda dari `latest_price` → `UpdateMaterialPrice` dengan sumber `PurchaseOrder` dan reference PO;
  - struktur atau takaran BOM yang berbeda dari template → `SyncProductBom` untuk produk tersebut;
  - kalau dua item dengan produk yang sama sama-sama minta sinkronisasi dengan BOM berbeda, **ditolak** dengan error validasi.
- **Pengecualian arsitektur yang disetujui:** sinkronisasi dipanggil **langsung** (action Material dan Product) di dalam transaksi Issue atau Revisi, bukan lewat event. Alasannya, ini perintah eksplisit user yang harus atomik dengan penerbitan PO.
- Snapshot BOM di PO tidak pernah berubah walaupun master berubah setelahnya. Satu-satunya cara mengubahnya adalah revisi.

## Revisi (keputusan #6)

`RevisePurchaseOrder(PurchaseOrder, array $data, string $reason, User $actor)`:
1. Lock PO dan pastikan statusnya Issued.
2. Simpan snapshot versi saat ini ke `purchase_order_revisions`.
3. Terapkan perubahan:
   - qty, harga, dan notes item;
   - tambah item;
   - hapus item;
   - BOM item;
   - header: `customer_po_number`, termin, `notes`, diskon, dan flag pajak.
4. `revision++`, hitung ulang total dan HPP, sinkronkan master sesuai checkbox, lalu catat audit.

Aturannya:
- qty item ≥ `delivered_quantity`;
- item dengan `delivered_quantity` > 0 tidak boleh dihapus;
- harga item terkunci kalau `invoiced_quantity` > 0;
- diskon dan flag pajak terkunci kalau ada item dengan `invoiced_quantity` > 0;
- revisi tanpa perubahan apa pun ditolak, supaya tidak ada versi kosong;
- di Fase 4 nilai delivered dan invoiced masih 0, tetapi semua aturan wajib dites dengan factory yang mengisi kolom tersebut.

## UI

**Index:**
- filter status, `delivery_status`, tanggal, klien, dan nomor;
- kolom nomor memakai `display_number`.

**Form draft dan form revisi** (form revisi memakai field alasan wajib):
- baris item: produk, qty, harga, catatan;
- **panel BOM per item** yang bisa dibuka dan ditutup, berisi tabel material, takaran, dan harga, tombol tambah/hapus baris material, serta checkbox sinkron (hanya untuk pemegang `material.sync_master`);
- memilih produk di baris baru mengisi BOM dari template beserta harga terkini; data template dikirim lewat data attribute atau JSON di halaman, tanpa AJAX, kecuali memang perlu;
- semuanya memakai vanilla JS.

**Detail:**
- header, item beserta BOM, total, **HPP dan margin** (total sebelum pajak − HPP);
- `delivery_status`;
- riwayat revisi (lihat isi versi lama);
- tombol aksi mengikuti status dan permission.

**Quotation:**
- di halaman detail Quotation `Approved`, tombol "Buat PO" (`purchase_order.create`);
- di Quotation `Converted`, link ke PO-nya.

Teks terjemahan di `app/Domains/PurchaseOrder/lang/id.json`. Sidebar: link Purchase Orders.

## Test tambahan di luar 8 butir skill

- Konversi: data tersalin; QT berubah menjadi Converted; hapus draft atau void PO mengembalikan QT menjadi Approved; tidak bisa mengonversi dua kali; QT Converted tidak bisa di-void.
- Sinkronisasi master:
  - user dengan `sync_master` memicu price history bersumber PurchaseOrder dan memperbarui template BOM;
  - checkbox tidak dicentang tidak mengubah master;
  - user tanpa hak yang memanipulasi request tetap tidak mengubah master;
  - konflik dua item ditolak;
  - snapshot PO lama tidak berubah saat master berubah.
- Revisi:
  - nomor tampil `-REV1`;
  - snapshot versi lama lengkap;
  - semua aturan delivered/invoiced dites lewat factory;
  - ID item stabil;
  - revisi kosong ditolak.
- HPP dan margin dihitung benar.
- Test dijalankan di MySQL (`DB_DATABASE=acm_o2c_test_sunyotok ... --parallel`).

## Di luar cakupan Fase 4

- Surat Jalan dan refresh `delivered_quantity` (Fase 5).
- Invoice (Fase 6).
- Closed (Fase 7).
- Cetak (Fase 8).

## Revisi kontrak: sinkronisasi hanya untuk perubahan user (2026-12-09)

Menggantikan aturan "harga beda dari `latest_price` → update". Tujuannya, harga lama di snapshot PO tidak menimpa master yang sudah naik.

**Baseline.** Setiap baris BOM di PO menyimpan nilai acuan saat material itu ditarik:
- `purchase_order_item_materials.baseline_unit_price` (nullable): harga master saat baris ditarik atau ditambahkan;
- `purchase_order_items.baseline_bom` (json `{material_id: quantity_per_unit}`): template BOM produk saat item ditarik. Kode tidak boleh bergantung pada urutan key.

**Sinkronisasi harga.** Hanya untuk material yang `unit_price`-nya **berbeda dari `baseline_unit_price`**. Master di-update ke harga PO (yang terakhir menang, dan tercatat di history).

**Sinkronisasi struktur BOM.** Hanya kalau BOM item (himpunan material dan takarannya) **berbeda dari `baseline_bom`**. Sebelum menulis ke template:
- kalau template produk saat ini **tidak sama** dengan `baseline_bom` (template diubah orang lain sejak ditarik), sinkronisasi **ditolak** dengan error validasi "Template BOM produk sudah berubah sejak PO ini dibuat. Muat ulang BOM dari template atau hilangkan centang sinkron.";
- UI menyediakan tombol "Muat ulang BOM dari template" per item (hanya di draft dan form revisi).

**Setelah sinkronisasi berhasil** (saat issue atau revisi), baseline diperbarui ke nilai yang baru disinkronkan.

**Diterima dari usulan Sunyotok:**
- Sinkronisasi hanya jalan kalau user yang **menerbitkan atau merevisi** punya `material.sync_master`. Kalau ada item yang dicentang tapi user tersebut tidak punya hak itu, halaman konfirmasi issue atau revisi menampilkan info "Sinkronisasi master tidak dijalankan karena Anda tidak punya hak".
- BOM kosong tidak pernah disinkronkan.
- Konflik harga untuk material yang sama di antara item yang berbeda ditolak.
- Klien PO hasil konversi tidak bisa diganti, dan produk di item lama tidak bisa diganti saat revisi.
- Revisi memakai tarif pajak yang sudah di-snapshot. Tarif baru hanya diambil kalau ada flag pajak yang baru dicentang.
- Perubahan centang sinkron saja tidak dihitung sebagai revisi.
- Role `sales` mendapat `purchase_order.delete` (untuk draft). Kontrak Fase 1 sudah disesuaikan.
- Baseline diambil dari master saat draft **disimpan di server**. Celah kecil antara form dibuka dan disimpan **diterima**, karena hanya bisa dipicu user yang memang punya `material.sync_master`.
- **Koreksi setelah QA #1:** konflik BOM untuk **produk yang sama** dinilai dari **semua** item produk itu yang dicentang, bukan hanya yang diubah. Kalau ada yang akan disinkronkan dan BOM item-item tercentang itu tidak identik (setelah normalisasi), issue atau revisi ditolak. Konflik **harga** tetap dinilai hanya dari harga yang diubah.
