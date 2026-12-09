# Kontrak Fase 6 — Invoice

Ditetapkan oleh Narto (PM sekaligus lead architect), 2026-12-09.

**Acuan:**
- PRD §4 Tahap 4, §3.2 (pajak), dan §6;
- keputusan #2 (status), #3 (prorata diskon dan pajak), #4 (tarif), #8 (nomor), #10 (void), dan #12 (SJ ditagih utuh);
- skill `o2c-transaction-document`;
- kontrak Fase 4 (`invoiced_quantity`, kunci harga dan diskon) dan kontrak Fase 5 (`invoice_status` di SJ, pola event di dalam lock).

**Developer:** Sunyotok, full-stack. Domain: `app/Domains/Invoice`.

## Tabel

### `invoices`

Kolom header standar dari skill, ditambah:

| Kolom | Tipe | Keterangan |
|---|---|---|
| `purchase_order_id` | FK, restrict | Wajib. Semua SJ dalam satu invoice berasal dari PO ini. |
| `billing_address` | text | Diisi dari alamat tagih klien saat draft dibuat, boleh diedit di draft, dan menjadi snapshot saat issue. |
| `payment_term_days` | | Snapshot dari PO. |
| `due_date` | date | Dihitung saat issue: `document_date` + `payment_term_days`. |
| `subtotal`, `discount_amount`, `dpp`, `vat_rate`, `vat_amount`, `income_tax23_rate`, `income_tax23_amount`, `grand_total` | | Rupiah utuh. Makna `grand_total` sama dengan di Quotation dan PO (`DocumentCalculator`). |
| `paid_amount` | unsignedBigInteger, default 0 | **Dimiliki domain Invoice**, diisi Fase 7. |

### `invoice_delivery_notes`

| Kolom | Keterangan |
|---|---|
| `invoice_id` | FK, cascade |
| `delivery_note_id` | FK, restrict |

Kombinasi keduanya unik. Satu SJ hanya boleh ada di satu invoice **aktif** (Issued, PartiallyPaid, atau Closed). Aturan ini dijaga di action di dalam lock, karena invoice yang di-void tetap menyimpan barisnya.

### `invoice_items`

Satu baris per item SJ:

| Kolom | Keterangan |
|---|---|
| `invoice_id` | FK, cascade |
| `delivery_note_item_id` | FK, restrict |
| `purchase_order_item_id` | |
| `product_id`, `product_code`, `product_name` | |
| `quantity` | Dari item SJ. |
| `unit_price` | Dari item PO saat issue. |
| `line_total` | |

Item invoice dibentuk ulang dari SJ terpilih setiap kali draft disimpan, lalu dibekukan saat issue. User **tidak** mengetik qty atau harga.

## Status

Enum `InvoiceStatus` (domain Invoice; nama ini sudah dipakai di Delivery untuk Uninvoiced/Invoiced, jadi beri nama **`InvoiceDocumentStatus`** atau sesuaikan namespace dengan jelas): `Draft`, `Issued`, `PartiallyPaid`, `Closed`, `Voided`.

Label Closed: "Lunas (Closed)". `PartiallyPaid` dan `Closed` diisi Fase 7; enum dan badge dibuat sekarang.

| Dari | Ke | Action | Permission |
|---|---|---|---|
| — | Draft | `CreateInvoiceDraft(PO, delivery_note_ids)` | `invoice.create` |
| Draft | (edit atau hapus) | `UpdateInvoiceDraft` / `DeleteInvoiceDraft` | `update` / `delete` |
| Draft | Issued | `IssueInvoice`: nomor `INV-ACM/YYYY/MM/XXX` dan semua snapshot | `invoice.update` |
| Issued | Voided | `VoidInvoice` (alasan wajib; ditolak kalau `paid_amount` > 0) | `invoice.approve` |

## Aturan pemilihan SJ (keputusan #12)

- Hanya SJ **Issued** dan **Uninvoiced** dari PO yang sama. SJ ditagih utuh.
- Draft **tidak** mencadangkan SJ, jadi dua draft boleh memilih SJ yang sama.
- **Issue** (pengecekan yang menentukan):
  1. Lock baris PO, lalu lock baris SJ terpilih (urutan: PO, lalu SJ, lalu invoice; sama seperti Fase 5).
  2. Pastikan PO berstatus `Issued`. Invoice untuk PO `Closed` atau `Voided` tidak boleh diterbitkan.
  3. Pastikan setiap SJ masih Issued dan tidak ada di invoice aktif lain. Kalau gagal, error validasi dan nomor tidak terpakai.
- Minimal satu SJ.

## Diskon dan pajak (keputusan #3) — termasuk aturan void di tengah

- Pajak **mewarisi PO dan terkunci**: flag dan tarif diambil dari snapshot PO (`vat_rate`, `income_tax23_rate`), bukan tarif berlaku hari ini. PPN dan PPh 23 dihitung dari **DPP invoice**, dibulatkan HalfUp.
- **Aturan diskon "menutup selisih"**, yang menjawab pertanyaan lama dari Fase 0. Tambahkan method baru di `DocumentCalculator`:

  ```
  share = round(D × (A + c) / S) − ΣshareAktif
  share dibatasi ke rentang [0, c]
  ```

  - `D` = `discount_amount` PO **saat ini**;
  - `S` = `subtotal` PO **saat ini**;
  - `A` = jumlah subtotal invoice **aktif** PO ini (tanpa invoice ini);
  - `c` = subtotal invoice ini;
  - `ΣshareAktif` = jumlah `discount_amount` invoice aktif PO ini.
- Tanpa void, hasilnya **identik** dengan `discountShareForInvoice` (pembulatan kumulatif). Kalau ada invoice di tengah yang di-void, invoice berikutnya otomatis menutup selisihnya. Begitu semua SJ tertagih, total diskon invoice aktif = `D` persis (kecuali batas rentang benar-benar terpakai, yang hanya terjadi di kasus ekstrem senilai rupiah).
- Dihitung saat **issue**, di dalam lock PO. Di draft hanya ditampilkan sebagai perkiraan.
- Docblock method wajib menjelaskan rumus ini. Method lama tetap ada.

## Efek ke dokumen lain (pola Fase 5)

Issue dan Void men-dispatch dua event **di dalam transaksi dan lock** (tidak after-commit, dengan alasan yang sama seperti Fase 5), masing-masing membawa **nilai absolut**:

| Event | Isi | Listener |
|---|---|---|
| `DeliveryNotesInvoiceStatusChanged` | `array<delivery_note_id, InvoiceStatus Delivery>` | Domain Delivery menulis `invoice_status`. |
| `InvoicedQuantitiesChanged` | `purchase_order_id`, `array<purchase_order_item_id, int>` total qty pada invoice aktif | Domain PO menulis `invoiced_quantity`. |

- Listener idempotent; kalau listener gagal, seluruh transaksi rollback.
- Domain Invoice hanya **membaca** PO dan SJ (dan me-lock barisnya), tidak pernah menulis ke tabel keduanya.
- **Void invoice** → SJ kembali `Uninvoiced`, `invoiced_quantity` PO turun, sehingga harga, diskon, dan pajak PO bisa terbuka lagi lewat aturan Fase 4.

## UI

**Detail PO:**
- tombol "Buat Invoice" (`invoice.create`; ditampilkan kalau ada SJ Uninvoiced, dibaca dari `delivered_quantity` > `invoiced_quantity`);
- link "Lihat Invoice" ke index invoice dengan filter PO.

**Form invoice:**
- header: tanggal, alamat tagih, catatan;
- daftar SJ Uninvoiced milik PO itu (checkbox, nomor SJ, tanggal, ringkasan item);
- pratinjau item dan total (perkiraan; nilai final dihitung saat issue).

Route pembuatan: `purchase-orders/{purchaseOrder}/invoices/create`.

**Detail invoice:**
- header, daftar SJ (link), item, rincian (subtotal, diskon, DPP, PPN, PPh 23, total), `due_date`, status;
- status **jatuh tempo** (accessor `isOverdue`: `due_date` < hari ini dan belum Closed atau Voided) ditampilkan sebagai badge "Jatuh tempo";
- void dengan alasan (partial modal yang sudah ada).

**Index:**
- filter status, jatuh tempo, tanggal, klien, PO, dan nomor.

**Detail SJ:** link ke invoice aktifnya. View SJ hanya boleh menampilkan link lewat route milik Invoice, dan tidak membaca tabel Invoice dari domain Delivery. Kalau sulit, cukup tampilkan badge `invoice_status`.

Teks terjemahan di `app/Domains/Invoice/lang/id.json`. Sidebar: Invoice.

## Test tambahan di luar 8 butir skill

- **Rumus diskon (unit test calculator):**
  - tanpa void, hasilnya sama dengan `discountShareForInvoice` untuk banyak kombinasi (dataset);
  - void di tengah lalu tagih ulang → total diskon aktif = D;
  - D = 0;
  - diskon persen;
  - subtotal PO berubah karena revisi item yang belum ditagih → total tetap = D setelah semua tertagih.
- Gabungan 2 SJ dari PO yang sama dalam 1 invoice. SJ dari PO lain ditolak.
- Dua draft memilih SJ yang sama: yang pertama issue sukses, yang kedua ditolak dan nomor tidak terpakai.
- Void invoice → SJ kembali Uninvoiced, dan `invoiced_quantity` turun. Void dengan `paid_amount` > 0 (lewat factory) ditolak.
- Integrasi Fase 4 dan 5 dengan data sungguhan:
  - revisi PO: harga item yang sudah ditagih dan diskon/pajak ditolak;
  - void SJ yang sudah ditagih ditolak;
  - setelah invoice di-void, keduanya boleh lagi.
- Pajak memakai tarif snapshot PO walaupun tarif berlaku sudah berubah (buat tarif baru di test).
- `due_date` dan `isOverdue` (pakai `travelTo`).
- Kegagalan listener membuat issue rollback.
- **Test penerimaan:** setiap skenario di brief QA `docs/qa/fase-6.md` (dibuat Narto) wajib punya padanan test di `tests/Feature/Invoice/InvoiceAcceptanceTest.php`, dengan nama test berawalan ID skenario (misalnya `V1 ...`). Brief menyusul sebelum bagian C.
- Test dijalankan di MySQL: `DB_DATABASE=acm_o2c_test_sunyotok ... --parallel`.

## Di luar cakupan Fase 6

- Pembayaran, PartiallyPaid/Closed, Kwitansi, dan closing PO (Fase 7).
- Cetak (Fase 8).
- Laporan AR (Fase 10).

## Deviasi yang disetujui (review parsial)

1. Kolom `amount_due` = `grand_total` − `income_tax23_amount`, dengan label UI "Jumlah yang harus dibayar". Fase 7 memakai kolom ini sebagai dasar sisa tagihan.
2. PO tanpa termin dianggap 0 hari, jadi `due_date` = `document_date`.
3. Diskon di draft hanya perkiraan. Nilai final dihitung saat issue sesuai urutan terbit.
4. Transisi status: Issued → PartiallyPaid/Closed/Voided; PartiallyPaid ↔ Issued/Closed; Closed → Issued/PartiallyPaid (untuk membuka kembali di Fase 7). Void hanya dari Issued.

## Koreksi setelah QA #1 (2026-12-09)

**Celah dari eksplorasi QA:** revisi PO yang menurunkan harga item yang belum ditagih, sementara diskon nominalnya besar, bisa membuat sisa diskon lebih besar dari sisa nilai yang belum ditagih. Akibatnya batas rentang terpakai, dan total diskon kurang dari D (di percobaan QA selisihnya Rp363.633).

**Aturan baru:** batas rentang tidak boleh bisa dicapai lewat revisi.
- PO mendapat kolom `invoiced_subtotal` dan `invoiced_discount` (unsignedBigInteger, default 0), **dimiliki domain PO**. Keduanya diisi oleh listener yang sama dengan `invoiced_quantity`; payload event `InvoicedQuantitiesChanged` ditambah total absolut subtotal dan diskon invoice aktif.
- `RevisePurchaseOrder` menolak revisi kalau setelah perhitungan ulang tidak berlaku `invoiced_discount ≤ D_baru ≤ invoiced_discount + (S_baru − invoiced_subtotal)`. Pesan: "Revisi ini membuat sisa diskon tidak sesuai dengan sisa nilai yang belum ditagih."
- Batas rentang di calculator tetap ada sebagai pengaman terakhir.

**UI:** badge invoice yang lewat jatuh tempo memakai label **"Lewat jatuh tempo"**, karena label tanggalnya sudah memakai "Jatuh tempo".
