# PRD — ACM O2C & Production System

> Sumber: [Google Doc](https://docs.google.com/document/d/1hpt7bts1070iCrLCpywRo4rZLggikpYLD0Fi5xeVnv0/edit). Salinan markdown per 2026-12-08; kalau berbeda, Google Doc yang berlaku.

- **Nama Produk:** ACM O2C & Production System (Order-to-Cash & Trolley Manufacturing)
- **Versi:** 1.1 (Final Scope)
- **Status:** Ready for Development
- **Target Pengguna:** Internal Perusahaan (Web-Based Desktop)

## 1. Ringkasan Eksekutif & Tujuan Produk

Sistem ini adalah aplikasi web internal perusahaan yang dirancang untuk mendigitalisasi dan mengintegrasikan alur kerja penjualan, perhitungan material produksi (Bill of Materials), pengiriman barang, hingga penagihan dan pelunasan untuk produk Trolley.

### Tujuan Utama

- Menghilangkan pencatatan manual terpisah antara penawaran, kebutuhan material produksi, pengiriman, dan penagihan.
- Menjaga akurasi harga pokok material melalui opsi sinkronisasi otomatis antara transaksi Purchase Order (PO) dan Master Data Material.
- Mendukung operasional pengiriman dan penagihan bertahap (parsial) serta pencetakan dokumen fisik menggunakan printer Dot Matrix.

## 2. Role-Based Access Control (RBAC) & Manajemen Pengguna

Sistem menggunakan arsitektur Dynamic RBAC di mana hak akses tidak dikunci mati per jabatan saja, melainkan dapat dikonfigurasi secara granular (Create, Read, Update, Delete, Approve, Print) berdasarkan Role maupun User-Specific Override (penyesuaian akses per individu user).

### Matrix Role Standar (Dapat Disesuaikan per User)

- Super Admin / IT: Akses penuh ke seluruh modul, manajemen user, dan konfigurasi permission RBAC.
- Sales / Admin Penjualan: Membuat Quotation, mengonversi ke PO, melihat status pengiriman dan pembayaran.
- Produksi / PPIC & Gudang: Mengelola Master Data Produk & Material, menyesuaikan BOM pada PO, menerbitkan Surat Jalan.
- Finance / Accounting: Menerbitkan Invoice berdasarkan Surat Jalan, memverifikasi pembayaran, melakukan Closing transaksi, dan mencetak Kwitansi.
- Manajemen / Direktur: Akses baca penuh ke seluruh transaksi dan Dashboard Report.

## 3. Aturan Standar Dokumen, Pajak, & Revisi

### 3.1. Format Penomoran Otomatis (Auto-Numbering)

Setiap dokumen operasional memiliki kode nomor otomatis dengan suffix perusahaan -ACM dan nomor urut yang di-reset secara bulanan (KODE-ACM/YYYY/MM/XXX):
- Quotation: QT-ACM/2026/12/001
- Purchase Order (PO): PO-ACM/2026/12/001 (Jika revisi, ditambahkan suffix revisi seperti PO-ACM/2026/12/001-REV1)
- Surat Jalan: SJ-ACM/2026/12/001
- Invoice: INV-ACM/2026/12/001
- Kwitansi: KW-ACM/2026/12/001

### 3.2. Komponen Pajak & Diskon (Opsional per Transaksi)

Pada dokumen Quotation, PO, dan Invoice tersedia opsi komponen finansial yang bersifat opsional menggunakan checkbox (dapat diaktifkan atau dinonaktifkan sesuai kesepakatan per transaksi):
- Checkbox Diskon: Potongan harga (nominal atau persentase).
- Checkbox PPN: Pajak Pertambahan Nilai sesuai tarif berlaku.
- Checkbox PPh 23: Pemotongan PPh Pasal 23 (khusus transaksi jasa perakitan/custom).
- Catatan: Sistem tidak menyertakan komponen ongkos kirim (shipping cost) terpisah.

### 3.3. Aturan Revisi PO & Pembatalan (Void)

- Mekanisme Revisi PO: Apabila PO sudah diterbitkan atau sudah berjalan dan membutuhkan perubahan (seperti perubahan kuantitas atau harga), perubahan tidak dilakukan dengan menimpa data lama secara langsung, melainkan melalui fitur Revisi PO. Sistem menyimpan riwayat versi revisi PO dan memvalidasi agar kuantitas revisi tidak lebih kecil dari jumlah unit yang sudah terkirim di Surat Jalan.
- Ruang Lingkup Retur: Fitur retur barang setelah Surat Jalan terbit berada di luar cakupan (out of scope) pada versi 1.1 ini.

## 4. Alur Kerja Utama (End-to-End Business Flow)

### Tahap 1: Penawaran (Quotation)

- User membuat dokumen Quotation untuk klien (memilih data klien, tipe produk trolley, kuantitas, harga jual, termin pembayaran, masa berlaku penawaran, serta opsi checkbox Diskon/PPN/PPh 23).
- Status Quotation: Draft -> Sent -> Approved / Rejected / Expired.
- Quotation yang berstatus Approved dapat langsung dikonversi menjadi Purchase Order (PO) tanpa input ulang data dasar.

### Tahap 2: Purchase Order (PO) & Dynamic Bill of Materials (BOM)

- Penerbitan PO berdasarkan Quotation yang disetujui (atau input PO langsung jika diperlukan).
- Mekanisme Auto-BOM & Controlled Sync Master Data:
  - Saat produk Trolley dipilih di dalam PO, sistem secara otomatis menarik susunan material standar dari template BOM produk tersebut beserta harga satuan terbaru dari Master Data Material.
  - User berwenang dapat mengedit rincian material langsung di dalam PO (menambah material, menghapus material, mengubah takaran/qty, atau memperbarui harga satuan material).
  - Opsi Checkbox Sinkronisasi Master Data: Tersedia checkbox "Simpan perubahan material & harga ke Master Data" (secara default tercentang).
    - Jika tercentang: Saat PO disimpan, sistem otomatis memperbarui Master Data Material dan Template BOM produk menjadi versi terbaru (latest), sehingga transaksi berikutnya otomatis menggunakan data mutakhir.
    - Jika tidak dicentang: Perubahan komposisi material dan harga hanya berlaku lokal untuk PO tersebut (cocok untuk pesanan trolley custom khusus satu klien tanpa mengubah standar utama).
  - Setiap PO menyimpan snapshot rincian materialnya sendiri sehingga histori HPP pada PO lama tidak berubah ketika Master Data diperbarui di masa mendatang.

### Tahap 3: Surat Jalan (Pengiriman Bertahap / Parsial)

- Surat Jalan diterbitkan berdasarkan referensi PO yang aktif.
- Dukungan Pengiriman Bertahap (Partial Delivery):
  - Satu PO dapat memiliki lebih dari satu Surat Jalan (misal: PO 100 unit trolley dikirim 40 unit di Surat Jalan #1, dan 60 unit di Surat Jalan #2).
  - Sistem menghitung dan menampilkan sisa kuantitas (remaining qty) yang belum terkirim secara otomatis dan mencegah pengiriman melebihi jumlah pesanan pada PO.
- Status pengiriman pada PO otomatis diperbarui menjadi Partially Delivered atau Fully Delivered.

### Tahap 4: Invoice (Penagihan Bertahap / Parsial)

- Invoice diterbitkan berdasarkan Surat Jalan yang telah keluar (bukan langsung dari PO, untuk menjamin penagihan sesuai barang yang benar-benar terkirim).
- Dukungan Penagihan Fleksibel:
  - 1 Surat Jalan dapat dibuatkan 1 Invoice, atau beberapa Surat Jalan dari PO yang sama dapat digabungkan ke dalam 1 Invoice.
  - Sistem melacak Surat Jalan mana saja yang sudah ditagihkan (Invoiced) dan mana yang belum (Uninvoiced) agar tidak terjadi penagihan ganda.

### Tahap 5: Pembayaran, Closing & Kwitansi

- Pencatatan pembayaran masuk terhadap Invoice (mendukung pelunasan penuh maupun cicilan/termin pembayaran).
- Aturan Closing:
  - Ketika total pembayaran atas sebuah Invoice telah lunas (Paid), status Invoice berubah menjadi Closed.
  - Apabila seluruh kuantitas pada PO telah terkirim penuh (Fully Delivered) dan seluruh Invoice terkait telah lunas (Paid), maka status PO utama otomatis berubah menjadi Closed.
- Opsi Cetak Kwitansi: Tombol cetak Kwitansi otomatis aktif/tersedia untuk setiap pembayaran yang telah terverifikasi lunas.

## 5. Spesifikasi Teknis & Fitur Pendukung

### 5.1. Master Data & Database Harga

Penginputan Master Data dilakukan secara langsung melalui antarmuka aplikasi (CRUD standar):
- Master Klien: Nama perusahaan, alamat pengiriman, alamat penagihan, NPWP, kontak PIC.
- Master Produk (Trolley): Kode produk, nama/tipe trolley, spesifikasi, harga jual standar, dan relasi ke daftar material (BOM).
- Master Data Material: Kode material, nama material, satuan (kg, batang, pcs, meter, dll.), stok (opsional/referensi), dan harga satuan terkini (Latest Price) beserta riwayat perubahan harga (price history log).

### 5.2. Dukungan Cetak Printer Dot Matrix

Sistem menyediakan opsi mode cetak khusus yang dioptimalkan untuk Printer Dot Matrix (kertas continuous form / rangkap NCR) pada 3 dokumen operasional utama:
- Surat Jalan
- Invoice
- Kwitansi
Persyaratan Teknis Cetak Dot Matrix:
- Mekanisme Cetak: Menggunakan dialog print standar browser (Browser Print dengan stylesheet @media print khusus) tanpa memerlukan instalasi aplikasi print bridge tambahan di PC klien.
- Desain Layout Khusus: Menggunakan font monospaced (seperti Courier New / Consolas), garis tabel tipis sederhana tanpa blok warna latar (background shading) atau elemen grafis berat agar jarum printer dot matrix bekerja cepat dan tembus hingga kertas rangkap NCR.
- Ukuran Kertas: Default dikonfigurasi untuk kertas continuous form ukuran Half Page (9.5 x 5.5 inch / dibagi dua), dengan struktur template CSS yang modular agar mudah disesuaikan kembali apabila spesifikasi fisik printer perusahaan telah ditetapkan secara final.
- Pilihan Mode Cetak: Setiap dokumen menyediakan dua tombol/opsi cetak: Mode Dot Matrix (Continuous Form) dan Mode Standar (A4 PDF).

### 5.3. Dashboard Report

Halaman utama setelah login yang menyajikan ringkasan operasional dan finansial secara real-time (dilengkapi filter rentang tanggal bebas (date-to-date tanpa batas) serta opsi perbandingan periode tahunan (Year-over-Year / YoY)):
- KPI Summary Cards: Total Nilai Quotation, Total PO Aktif, Total Barang Terkirim vs Sisa PO, Total Tagihan (Unpaid Invoice), dan Total Pendapatan Lunas (Closed).
- Monitoring Pipeline Transaksi: Grafik atau tabel status perjalanan order (Quote -> PO -> Surat Jalan -> Invoice -> Closed).

### 5.4. Modul Laporan Detail (Reports) & Export Data

Seluruh laporan dilengkapi filter rentang tanggal bebas (date-to-date tanpa batas), opsi perbandingan tahunan (Year-over-Year / YoY), filter klien, tipe trolley, status dokumen, serta tombol Export Excel (.xlsx) dan PDF:
- Laporan Penjualan & Pipeline (Sales):
  - Sales Summary & Conversion Report: Perbandingan total nilai Quotation terhadap PO yang berhasil terbit (win rate), dikelompokkan per klien, tipe produk trolley, atau bulan, serta mendukung perbandingan kinerja antar periode termasuk perbandingan tahunan (YoY).
  - PO Fulfillment & Sisa Pengiriman (Outstanding PO): Daftar PO aktif yang menampilkan kuantitas pesan, kuantitas terkirim (berdasarkan Surat Jalan), dan sisa unit yang belum dikirim.
- Laporan Produksi & Material (BOM & Costing):
  - Material Requirement & Usage Report: Rekap total kebutuhan material dari seluruh PO berjalan sebagai acuan estimasi belanja bahan baku.
  - Gross Profit / Margin per PO (HPP vs Harga Jual): Perbandingan nilai jual PO terhadap total biaya material (snapshot BOM saat PO dibuat) untuk memantau margin bersih per pesanan.
  - Material Price History Log: Riwayat perubahan harga satuan material dari waktu ke waktu hasil sinkronisasi PO ke Master Data.
- Laporan Pengiriman & Penagihan (Logistik & Finance):
  - Uninvoiced Delivery Report (Surat Jalan Belum Ditagih): Daftar Surat Jalan yang sudah keluar namun belum dibuatkan Invoice agar tidak ada pengiriman yang terlewat tagih.
  - Accounts Receivable (AR) & Aging Piutang: Daftar Invoice belum lunas yang dikelompokkan berdasarkan umur jatuh tempo (Belum Jatuh Tempo, 1–30 hari, 31–60 hari, >60 hari).
  - Cash Collection / Rekap Pembayaran & Kwitansi: Laporan uang masuk per periode berdasarkan pembayaran Invoice dan nomor Kwitansi yang terbit.
- Laporan Pajak (Finance / Accounting):
  - Rekap PPN & PPh 23: Daftar Invoice yang dikenakan PPN maupun potongan PPh 23 dalam periode terpilih untuk mempermudah rekonsiliasi pajak bulanan.

### 5.5. Panduan Desain Antarmuka (UI/UX & Palet Warna)

Antarmuka aplikasi dirancang bersih, profesional, dan nyaman digunakan untuk operasional harian dengan skema warna Modern Corporate Blue:
- Warna Dasar (Base Background):
  - Main Canvas / Card: #FFFFFF
  - Page Background / Area Luar: #F8FAFC
- Warna Utama / Aksen (Primary Accent - Biru):
  - Primary Button / Active Menu: #2563EB (Royal Blue)
  - Hover State: #1D4ED8 (Deep Blue)
  - Soft Highlight / Badge BG: #EFF6FF (Ice Blue)
- Warna Pendukung (Secondary / Neutral - Abu-abu):
  - Teks Utama: #0F172A
  - Teks Sekunder / Label: #64748B
  - Border Tabel & Input: #E2E8F0
- Status Badge Semantik (Opsional/Terbatas): Menggunakan aksen lembut hanya untuk penanda status dokumen (Draft, Partial, Overdue, Closed/Paid) agar mudah dipindai secara visual.

## 6. Infrastruktur Deployment & Keamanan Data

- Lingkungan Hosting: Aplikasi di-deploy pada Hostinger (hPanel) (mendukung stack PHP/Laravel atau Node.js dengan database MySQL/MariaDB sesuai arsitektur teknis yang ditetapkan tim developer).
- Keamanan Akses & Backup: Menggunakan koneksi HTTPS (SSL), enkripsi password standar, serta pemanfaatan fitur automated daily/weekly backup pada Hostinger hPanel untuk database dan file aplikasi.
- Audit Trail / Activity Log: Setiap aksi krusial (terutama perubahan otomatis pada Master Data Material/BOM dari PO, Revisi PO, penerbitan Surat Jalan, dan perubahan status pembayaran) mencatat User ID, Timestamp, nilai sebelum (old value), dan nilai sesudah (new value).
- Validasi Integritas Data: Dokumen yang sudah memiliki turunan aktif (misal: PO yang sudah punya Surat Jalan, atau Surat Jalan yang sudah punya Invoice) tidak dapat dihapus sembarangan tanpa prosedur pembatalan (void) yang memiliki otorisasi khusus.
