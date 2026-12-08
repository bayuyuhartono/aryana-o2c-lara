# Review PRD — ACM O2C & Production System v1.1

Review teknis atas [prd.md](prd.md), 2026-12-08. Isinya tiga bagian:

1. **Pertanyaan terbuka**: hal yang perlu diputuskan product owner sebelum modul terkait dikerjakan.
2. **Pemetaan ke arsitektur**: cara PRD diterjemahkan ke struktur kode.
3. **Risiko teknis dan dependensi**: hal yang perlu dicek atau disetujui lebih dulu.

Kolom **Keputusan** di bagian 1 diisi setelah dibahas, supaya dokumen ini sekaligus jadi catatan keputusan.

---

## 1. Pertanyaan terbuka

Diurutkan dari yang paling memengaruhi struktur database (makin awal, makin mahal kalau berubah belakangan).

| # | Topik | Pertanyaan | Kenapa penting | Usulan | Keputusan |
|---|---|---|---|---|---|
| 1 | Item dokumen (§4 Tahap 1–2) | Apakah satu Quotation/PO bisa berisi **beberapa tipe trolley** sekaligus? PRD menulis "tipe produk trolley" (tunggal). | Menentukan apakah dokumen dibuat header + baris item, dan apakah BOM melekat per item. | Header + item; tiap item punya snapshot BOM sendiri. | **Ya.** Quotation, PO, SJ, dan Invoice memakai header + baris item. Tiap item PO punya snapshot BOM sendiri. Satu PO dengan satu tipe trolley cukup diisi satu baris. |
| 2 | Status Invoice (§4 Tahap 4–5) | Apakah **Paid** dan **Closed** dua status berbeda? Status lengkap invoice belum ditulis. | Enum status dipakai di seluruh laporan (AR Aging, Cash Collection). | Draft → Issued → Partially Paid → Paid/Closed, plus Void. Paid dan Closed digabung. | **Digabung.** Status: Draft → Issued → Partially Paid → Closed, plus Void. Di UI, Closed ditampilkan sebagai "Lunas (Closed)". |
| 3 | Pajak & diskon di penagihan parsial (§3.2, §4 Tahap 4) | Kalau PO punya diskon nominal dan ditagih lewat beberapa invoice, diskonnya **diprorata** atau dibebankan ke satu invoice? Checkbox PPN/PPh 23 di invoice **mewarisi dari PO** atau bisa diubah? | Total invoice harus konsisten dengan total PO. Laporan pajak bergantung pada aturan ini. | Diskon diprorata per qty. Pajak mewarisi dari PO dan terkunci. | **Diskon diprorata berdasarkan nilai** (bukan per qty, karena harga tiap item bisa beda). Pembagiannya memakai pembulatan kumulatif (berdasarkan subtotal yang sudah ditagih), jadi diskon tiap invoice tidak pernah melebihi subtotalnya dan invoice penutup otomatis menerima sisanya, sehingga totalnya sama persis dengan PO. **PPN/PPh 23 mewarisi dari PO dan terkunci.** Kalau perlu diubah, lewat Revisi PO. PPN dan PPh 23 dihitung dari DPP masing-masing invoice (sesuai faktur pajak), jadi jumlahnya boleh selisih ±Rp1 dari PO karena pembulatan. Semua nominal dibulatkan ke rupiah utuh (HalfUp). |
| 4 | Tarif pajak (§3.2) | Tarif PPN dan PPh 23 disimpan sebagai **setting** (mis. 11%/12%, 2%)? Tarif yang dipakai disimpan per dokumen? | Tarif bisa berubah, dan dokumen lama tidak boleh ikut berubah. | Setting dengan tanggal berlaku; tarif di-snapshot per dokumen. | **Setting dengan tanggal berlaku**, diubah oleh Super Admin/Finance. Tarif di-snapshot per dokumen. Nilai awal PPN 11% efektif dan PPH 23 2%. *Nilai awal perlu dikonfirmasi Finance klien.* |
| 5 | Verifikasi pembayaran (§2, §4 Tahap 5) | Finance "memverifikasi pembayaran": berarti ada status **Pending Verification** sebelum Verified? Kwitansi dicetak **per pembayaran** (per cicilan) atau per invoice? Bagaimana kalau ada **kelebihan bayar**? | Menentukan alur dan nomor KW. | Pembayaran: Pending → Verified. Satu KW per pembayaran terverifikasi. Kelebihan bayar ditolak. | **Pending → Verified / Rejected.** Hanya pembayaran Verified yang mengurangi sisa tagihan. **Satu nomor KW per pembayaran Verified** (per cicilan). **Kelebihan bayar ditolak** saat input (maksimal = sisa tagihan). |
| 6 | Revisi PO (§3.3) | Revisi disimpan sebagai **versi baru** (`-REV1`) dan versi lama tetap bisa dilihat? Bolehkah **harga** direvisi kalau sebagian sudah di-invoice? | PRD baru membatasi qty ≥ yang sudah terkirim; harga belum diatur. | Tabel versi PO. Harga tidak bisa diubah untuk qty yang sudah di-invoice. | **Versi baru (`-REV1`, `-REV2`, …)**, versi lama read-only dan bisa dilihat. Qty revisi ≥ qty terkirim. **Harga item terkunci begitu item itu sudah punya invoice**; item yang belum ditagih boleh diubah harganya. Revisi wajib isi alasan. |
| 7 | Sinkronisasi BOM ke master (§4 Tahap 2) | Checkbox "Simpan ke Master Data" **default tercentang**. Siapa yang boleh mencentang? Bagaimana kalau dua PO menyimpan harga berbeda untuk material yang sama? | Default tercentang membuat master mudah berubah tanpa sengaja. Yang terakhir disimpan akan menimpa. | Default **tidak tercentang**, butuh permission khusus, dan tiap perubahan tercatat di price history + audit log. | **Checkbox hanya muncul untuk user dengan permission khusus sinkronisasi master** (default: PPIC dan Super Admin). Default tetap **tercentang** sesuai PRD untuk user tersebut. Yang terakhir disimpan menang, dan tiap perubahan tercatat di price history + audit log (PO sumber, user, nilai lama/baru). |
| 8 | Penomoran (§3.1) | Nomor dokumen yang di-void boleh **bolong**? Reset bulanan mengikuti **tanggal dokumen** atau tanggal input? | Input dokumen mundur tanggal bisa menghasilkan urutan yang aneh. | Nomor tidak dipakai ulang (boleh bolong). Reset mengikuti tanggal dokumen. | **Boleh bolong**, nomor void tidak dipakai ulang. **Reset mengikuti tanggal dokumen.** Nomor diberikan saat dokumen di-issue (bukan saat Draft), supaya draft yang dibuang tidak menghabiskan nomor. |
| 9 | Permission "Approve" (§2) | Dokumen mana yang butuh **approval internal**? Status Approved di Quotation adalah persetujuan klien, bukan approval internal. | Kalau ada approval internal, perlu status dan alur tambahan. | Konfirmasi: apakah ada approval internal sebelum QT dikirim atau PO diterbitkan? | **Tidak ada approval internal di v1.1.** Permission "Approve" dipakai untuk: menandai Quotation Approved (persetujuan klien), verifikasi pembayaran, dan void. *Perlu dikonfirmasi ke klien; kalau ternyata ada approval internal, masuk v1.2.* |
| 10 | Void (§6) | Siapa yang berwenang melakukan void? Void Surat Jalan **mengembalikan sisa qty PO**? Void Invoice **mengembalikan SJ jadi Uninvoiced**? | Efek berantai ke status dokumen lain. | Ya untuk keduanya. Void hanya bisa kalau tidak ada turunan aktif. | **Ya untuk keduanya.** Void butuh permission Approve di modul terkait (default: Finance untuk Invoice/Pembayaran, PPIC untuk SJ, Sales untuk QT/PO, Super Admin semua), wajib isi alasan, dan tercatat di audit log. Void hanya bisa kalau tidak ada turunan aktif: void dari bawah ke atas (Pembayaran → Invoice → SJ → PO). |
| 11 | Stok material (§5.1) | Stok "opsional/referensi" berarti **tidak ada pengurangan stok otomatis**? | Kalau ada pengurangan stok, scope-nya jauh lebih besar. | Tulis eksplisit: stok hanya informasi, tanpa mutasi otomatis. | **Stok hanya informasi**, diisi manual, tanpa mutasi otomatis. Manajemen stok di luar scope v1.1. |
| 12 | Gabung SJ dalam Invoice (§4 Tahap 4) | Bolehkah satu SJ ditagih **sebagian** (sisanya di invoice lain)? | Menentukan apakah pelacakan cukup per SJ atau harus per baris SJ. | Tidak: satu SJ ditagih utuh. | **Tidak.** Satu SJ ditagih utuh dalam satu invoice. Pelacakan Invoiced/Uninvoiced cukup per SJ. |

Keputusan di atas diisi oleh Narto (PM), 2026-12-09. Poin yang ditandai *miring* masih perlu konfirmasi klien; sisanya bisa langsung dipakai untuk development.

---|---|---|---|---|---|
| 1 | Item dokumen (§4 Tahap 1–2) | Apakah satu Quotation/PO bisa berisi **beberapa tipe trolley** sekaligus? PRD menulis "tipe produk trolley" (tunggal). | Menentukan apakah dokumen dibuat header + baris item, dan apakah BOM melekat per item. | Header + item; tiap item punya snapshot BOM sendiri. | |
| 2 | Status Invoice (§4 Tahap 4–5) | Apakah **Paid** dan **Closed** dua status berbeda? Status lengkap invoice belum ditulis. | Enum status dipakai di seluruh laporan (AR Aging, Cash Collection). | Draft → Issued → Partially Paid → Paid/Closed, plus Void. Paid dan Closed digabung. | |
| 3 | Pajak & diskon di penagihan parsial (§3.2, §4 Tahap 4) | Kalau PO punya diskon nominal dan ditagih lewat beberapa invoice, diskonnya **diprorata** atau dibebankan ke satu invoice? Checkbox PPN/PPh 23 di invoice **mewarisi dari PO** atau bisa diubah? | Total invoice harus konsisten dengan total PO. Laporan pajak bergantung pada aturan ini. | Diskon diprorata per qty. Pajak mewarisi dari PO dan terkunci. | |
| 4 | Tarif pajak (§3.2) | Tarif PPN dan PPh 23 disimpan sebagai **setting** (mis. 11%/12%, 2%)? Tarif yang dipakai disimpan per dokumen? | Tarif bisa berubah, dan dokumen lama tidak boleh ikut berubah. | Setting dengan tanggal berlaku; tarif di-snapshot per dokumen. | |
| 5 | Verifikasi pembayaran (§2, §4 Tahap 5) | Finance "memverifikasi pembayaran": berarti ada status **Pending Verification** sebelum Verified? Kwitansi dicetak **per pembayaran** (per cicilan) atau per invoice? Bagaimana kalau ada **kelebihan bayar**? | Menentukan alur dan nomor KW. | Pembayaran: Pending → Verified. Satu KW per pembayaran terverifikasi. Kelebihan bayar ditolak. | |
| 6 | Revisi PO (§3.3) | Revisi disimpan sebagai **versi baru** (`-REV1`) dan versi lama tetap bisa dilihat? Bolehkah **harga** direvisi kalau sebagian sudah di-invoice? | PRD baru membatasi qty ≥ yang sudah terkirim; harga belum diatur. | Tabel versi PO. Harga tidak bisa diubah untuk qty yang sudah di-invoice. | |
| 7 | Sinkronisasi BOM ke master (§4 Tahap 2) | Checkbox "Simpan ke Master Data" **default tercentang**. Siapa yang boleh mencentang? Bagaimana kalau dua PO menyimpan harga berbeda untuk material yang sama? | Default tercentang membuat master mudah berubah tanpa sengaja. Yang terakhir disimpan akan menimpa. | Default **tidak tercentang**, butuh permission khusus, dan tiap perubahan tercatat di price history + audit log. | |
| 8 | Penomoran (§3.1) | Nomor dokumen yang di-void boleh **bolong**? Reset bulanan mengikuti **tanggal dokumen** atau tanggal input? | Input dokumen mundur tanggal bisa menghasilkan urutan yang aneh. | Nomor tidak dipakai ulang (boleh bolong). Reset mengikuti tanggal dokumen. | |
| 9 | Permission "Approve" (§2) | Dokumen mana yang butuh **approval internal**? Status Approved di Quotation adalah persetujuan klien, bukan approval internal. | Kalau ada approval internal, perlu status dan alur tambahan. | Konfirmasi: apakah ada approval internal sebelum QT dikirim atau PO diterbitkan? | |
| 10 | Void (§6) | Siapa yang berwenang melakukan void? Void Surat Jalan **mengembalikan sisa qty PO**? Void Invoice **mengembalikan SJ jadi Uninvoiced**? | Efek berantai ke status dokumen lain. | Ya untuk keduanya. Void hanya bisa kalau tidak ada turunan aktif. | |
| 11 | Stok material (§5.1) | Stok "opsional/referensi" berarti **tidak ada pengurangan stok otomatis**? | Kalau ada pengurangan stok, scope-nya jauh lebih besar. | Tulis eksplisit: stok hanya informasi, tanpa mutasi otomatis. | |
| 12 | Gabung SJ dalam Invoice (§4 Tahap 4) | Bolehkah satu SJ ditagih **sebagian** (sisanya di invoice lain)? | Menentukan apakah pelacakan cukup per SJ atau harus per baris SJ. | Tidak: satu SJ ditagih utuh. | |

---

## 2. Pemetaan ke arsitektur

Kode disusun per domain bisnis di `app/Domains/{Domain}`.

| Domain | Cakupan PRD | Catatan |
|---|---|---|
| `Access` | §2: user, role, permission, override per user | Permission granular: create/read/update/delete/approve/print per modul. |
| `Customer` | §5.1 Master Klien | Alamat kirim dan alamat tagih terpisah, NPWP, PIC. |
| `Product` | §5.1 Master Produk + template BOM | |
| `Material` | §5.1 Master Material + price history | Price history diisi saat harga berubah (manual atau dari sinkronisasi PO). |
| `Quotation` | §4 Tahap 1 | Konversi ke PO tanpa input ulang. |
| `PurchaseOrder` | §4 Tahap 2, §3.3 | Revisi, snapshot BOM per PO, status pengiriman (Partially/Fully Delivered), Closed. |
| `Delivery` | §4 Tahap 3 | Surat Jalan parsial, validasi sisa qty. |
| `Invoice` | §4 Tahap 4 | Gabungan SJ dari PO yang sama, status Invoiced/Uninvoiced per SJ. |
| `Payment` | §4 Tahap 5 | Cicilan, verifikasi, Kwitansi. |
| `Reporting` | §5.3, §5.4 | Dashboard, 10 laporan, export Excel/PDF. |
| `Shared` | §3.1, §3.2, §6 | Penomoran dokumen, hitung diskon/pajak, audit log, format Rupiah. |

**Alur antar domain lewat event**, supaya tiap domain tidak saling mengubah data secara langsung:

```
QuotationApproved ──► (PurchaseOrder) siap dikonversi
DeliveryIssued    ──► (PurchaseOrder) update status pengiriman
InvoiceIssued     ──► (Delivery) tandai SJ Invoiced
PaymentVerified   ──► (Invoice) update status bayar ──► InvoicePaid ──► (PurchaseOrder) cek Closed
```

**UI**: palet §5.5 dijadikan satu tema daisyUI terang (`acm`). PRD tidak meminta dark mode.

**Cetak (§5.2)**: layout cetak terpisah dari layout aplikasi. Mode dot matrix memakai `@page { size: 9.5in 5.5in }`, font monospace, tanpa warna latar. Mode A4 dibuat sebagai PDF. Template CSS dibuat modular supaya ukuran kertas mudah diganti.

---

## 3. Risiko teknis & dependensi

### Hosting (§6)

- **Versi PHP**: aplikasi memakai Laravel 13 dan PHP 8.5. Perlu dipastikan plan Hostinger yang dipakai sudah menyediakan PHP 8.5.
- **Queue worker**: hosting shared umumnya tidak bisa menjalankan worker permanen. Export laporan besar perlu jalan sinkron atau lewat cron (`schedule:run`). Perlu dicek akses cron dan SSH di hPanel.
- **Database**: MySQL/MariaDB. Test lokal memakai SQLite, jadi query laporan (agregasi tanggal, YoY) perlu juga dites di MySQL.

### Dependensi yang perlu disetujui

| Kebutuhan | Kandidat | Dipakai untuk |
|---|---|---|
| RBAC + override per user | `spatie/laravel-permission` | §2 |
| Export Excel | `maatwebsite/excel` atau `openspout/openspout` | §5.4 |
| PDF A4 | `barryvdh/laravel-dompdf` | §5.2, §5.4 |
| Audit trail old/new value | `spatie/laravel-activitylog` atau dibuat sendiri | §6 |

### Performa laporan

Filter rentang tanggal bebas dan YoY di semua laporan butuh index di kolom tanggal dokumen, status, dan foreign key klien/produk sejak migration pertama. Dashboard "real-time" sebaiknya dihitung langsung per request dulu, lalu di-cache kalau terasa lambat.

### Integritas data

- **Penomoran bulanan** harus aman saat dua user menyimpan bersamaan: pakai tabel counter dengan row lock di dalam transaksi.
- **Snapshot**: harga, BOM, dan tarif pajak disimpan di dokumen saat dibuat, supaya HPP dan laporan lama tidak berubah ketika master data berubah (§4 Tahap 2 sudah mensyaratkan ini untuk BOM).
