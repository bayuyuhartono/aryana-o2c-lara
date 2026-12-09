# Kontrak Fase 10 — Laporan & Export

Ditetapkan oleh Narto, 2026-12-09.

**Acuan:**
- PRD §5.4;
- kontrak Fase 3–9 (status dan kolom setiap dokumen);
- kontrak Fase 9 (`DateRange`, aturan YoY, `LandingRoute`).

**Developer:** dua orang paralel, masing-masing di worktree sendiri.

| Developer | Worktree | Branch | Bagian |
|---|---|---|---|
| Handoko | `../aryana-o2c-lara-fase10h` | `phase-10-reports-core` | Infrastruktur laporan dan export, ditambah laporan R1, R3, R4, R5. |
| Sunyotok | `../aryana-o2c-lara-fase10s` | `phase-10-reports-finance` | Laporan R2, R6, R7, R8, R9. |

Semua kode berada di domain `app/Domains/Reporting`. Reporting hanya **membaca** model domain lain.

## Akses

- Melihat laporan: `report.read`.
- Export Excel/PDF: `report.print`.
- **Perubahan hak:** role `finance` mendapat `report.print`, karena Finance butuh export rekap pajak dan piutang. Sebelumnya hanya `management` yang punya hak ini. Handoko mengubah RoleSeeder, kontrak Fase 1, dan test hak default.
- `LandingRoute`: aktifkan kembali `reports.index`. Pengecekan `Route::has` dari Fase 9 bisa dihapus.

## Infrastruktur (Handoko, dikerjakan PERTAMA)

Kontraknya dibuat dulu, supaya Sunyotok bisa langsung menulis laporannya.

**Interface `Report`** (`app/Domains/Reporting/Reports/Contracts/Report.php`):
- `key(): string`, misalnya `outstanding-po`;
- `title(): string`;
- `filters(): array<ReportFilter>`, berisi daftar filter yang dipakai (`date_range`, `customer`, `product`, `status`, `as_of_date`, `group_by`, dan sebagainya);
- `supportsYearOverYear(): bool`;
- `columns(): array<ReportColumn>` (key, label, tipe `text|integer|rupiah|percent|date`, perataan);
- `rows(ReportCriteria): LazyCollection|iterable` untuk semua baris, dipakai export;
- `paginate(ReportCriteria, int $perPage): LengthAwarePaginator` untuk layar, 50 baris per halaman;
- `totals(ReportCriteria): array` berisi baris total, atau array kosong.

**`ReportCriteria`** adalah value object hasil validasi filter: `DateRange`, `customer_id`, `product_id`, `status`, `as_of_date`, `group_by`, dan `compare` (YoY).

**`ReportRegistry`** menyimpan daftar semua laporan. Masing-masing developer menambahkan laporannya **di baris terpisah**; konflik merge diselesaikan Narto.

**Satu controller generik:**
- `reports.index`: daftar laporan, dikelompokkan Penjualan, Produksi & Material, Pengiriman & Penagihan, dan Pajak;
- `reports.show {key}`: form filter, tabel ber-pagination, baris total, dan ringkasan YoY kalau didukung;
- `reports.export {key}?format=xlsx|pdf`.

**Export:**
- **Excel** memakai `maatwebsite/excel` (versi 4.0.7 terpasang; cek API v4 dengan search-docs atau README di vendor). Gunakan query atau generator supaya tidak memuat semuanya ke memori. Kolom rupiah berupa angka (bukan teks) dengan format `#,##0`. Baris judul memuat nama laporan, periode, dan filter.
- **PDF** memakai dompdf, A4 **landscape**, dengan header yang sama dan baris total.
- Nama file: `{key}_{from}_{to}.xlsx` atau `.pdf`.

**YoY** (kalau `supportsYearOverYear`): tampilkan total periode ini, total periode pembanding, dan perubahan %, memakai aturan Fase 9 (pembanding 0 → "—"). YoY **hanya untuk total**, tidak per baris.

**Filter:** input rusak → error validasi, tidak 500. Filter yang tidak dipakai sebuah laporan diabaikan.

## Definisi laporan (mengikat)

Semua rupiah dijumlahkan di database. Semua filter tanggal memakai `document_date` dokumen utama, kecuali disebut lain.

| # | Laporan | Pemilik | Definisi |
|---|---|---|---|
| **R1** | Ringkasan Penjualan & Konversi | Handoko | `group_by` = klien, produk, atau bulan. Per grup: jumlah dan nilai QT terkirim (status sama dengan KPI Fase 9), jumlah dan nilai QT yang **Converted**, **win rate** jumlah (Converted ÷ terkirim) dan win rate nilai, serta nilai PO terbit (Issued + Closed) di periode. Grup produk memakai item QT/PO. YoY: ya. |
| **R2** | PO Outstanding (sisa kirim) | Sunyotok | PO **Issued**. Satu baris per item yang sisanya > 0: nomor PO, klien, produk, qty pesan, terkirim, sisa, tanggal PO, umur (hari). Filter: periode, klien, produk. Total qty. YoY: tidak (snapshot). |
| **R3** | Kebutuhan Material | Handoko | Dari snapshot BOM item PO **Issued**. Per material: Σ(`quantity_per_unit` × qty pesan) sebagai kebutuhan total, Σ(`quantity_per_unit` × sisa belum terkirim) sebagai **kebutuhan sisa**, dan estimasi biaya sisa = kebutuhan sisa × `latest_price` master saat ini. Pembulatan rupiah per baris memakai HalfUp. Filter: periode PO, klien, produk. YoY: tidak. |
| **R4** | Margin per PO | Handoko | PO **Issued + Closed**. Nilai jual = `subtotal − discount_amount` (DPP, tanpa pajak), HPP = `material_cost_total`, margin = jual − HPP, margin % = margin ÷ jual (jual 0 → "—"). Filter: periode, klien, status. Total. YoY: ya (untuk total). |
| **R5** | Riwayat Harga Material | Handoko | `material_price_histories` per tanggal perubahan: material, harga lama, harga baru, selisih, sumber (manual atau PO + nomor PO), user. Filter: periode (tanggal perubahan), material (filter `product` diganti `material`). YoY: tidak. |
| **R6** | SJ Belum Ditagih | Sunyotok | SJ **Issued + Uninvoiced**: nomor SJ, tanggal, PO, klien, total qty, umur (hari sejak tanggal SJ). Filter: periode, klien. YoY: tidak. |
| **R7** | Piutang & Aging (AR) | Sunyotok | Invoice **Issued + PartiallyPaid**. Sisa = `amount_due − paid_amount`. Bucket berdasarkan `as_of_date` (default hari ini): Belum jatuh tempo (`due_date ≥ as_of`), 1–30, 31–60, >60 hari lewat. Satu baris per invoice dengan kolom bucket, ditambah total per bucket. Filter: klien, `as_of_date`, dan periode tanggal invoice (opsional). **Catatan:** dihitung dari status pembayaran **saat ini**, bukan rekonstruksi historis per `as_of_date`; tampilkan catatan ini di layar. YoY: tidak. |
| **R8** | Penerimaan Kas & Kwitansi | Sunyotok | Pembayaran **Verified** (bukan Voided) berdasarkan **`payment_date`**: tanggal, nomor KW, invoice, klien, metode, referensi, nominal. Total, ditambah subtotal per metode. Filter: periode, klien, metode. YoY: ya. |
| **R9** | Rekap PPN & PPh 23 | Sunyotok | Invoice **Issued, PartiallyPaid, Closed** (bukan Draft atau Voided): nomor, tanggal, klien, NPWP (snapshot), DPP, tarif dan nominal PPN, tarif dan nominal PPh 23. Filter: periode, klien, jenis pajak (semua, ada PPN, ada PPh 23). Total. YoY: ya. |

PRD menyebut "10 laporan", tetapi §5.4 berisi 9 laporan. Yang dibangun 9 laporan sesuai daftar di §5.4. *Ini perlu dikonfirmasi ke klien.*

## UI

- Sidebar: "Laporan" (`report.read`), menggantikan placeholder "modul mendatang".
- Halaman laporan: filter di atas, tombol "Export Excel" dan "Export PDF" (`report.print`), tabel dengan angka rata kanan, dan baris total yang tebal.
- Teks di `app/Domains/Reporting/lang/id.json`, satu file bersama. Handoko pemilik file ini; **Sunyotok menambahkan kunci di akhir file**, dan konflik diselesaikan Narto. Lang root tidak boleh diubah.

## Test (per laporan)

- **Definisi:** satu dokumen per status, termasuk yang tidak masuk definisi. Hanya yang sesuai yang muncul, dan angkanya dihitung manual.
- Batas periode inklusif; filter klien, produk, atau material bekerja.
- Total = Σ baris.
- YoY untuk laporan yang mendukung.
- Export: `xlsx` → 200, content-type Excel, dan isi sel bisa dibaca kembali (pakai reader paket atau `Excel::fake()` sesuai API v4). `pdf` → `application/pdf`. Tanpa `report.print` → 403.
- Tanpa `report.read` → 403. Input filter rusak → tidak 500.
- Batas jumlah query untuk halaman (tanpa N+1).
- Khusus R7: bucket di batas 0/1/30/31/60/61 hari. Khusus R3: pembulatan rupiah.
- **Test penerimaan:** nama test berawalan ID laporan, misalnya `R7 ...`.
- Test di MySQL dengan DB masing-masing.

## Urutan kerja

1. **Handoko:** interface, `ReportCriteria`, registry, controller, view, dan export (Excel + PDF), lengkap dengan test infrastruktur. Setelah itu **commit di branch-nya dan laporkan ke Narto**. Narto meneruskan ke Sunyotok supaya dia bisa `git merge phase-10-reports-core` ke branch-nya. Lalu R1, R3, R4, R5.
2. **Sunyotok:** sambil menunggu infrastruktur, tulis **query dan test definisi** R2, R6, R7, R8, R9 sebagai query class murni. Setelah infrastruktur di-merge ke branch-nya, bungkus masing-masing menjadi `Report`.

## Aturan kerja paralel

- Handoko: `Reporting/Reports/Contracts`, `Support`, `Http`, `ReportRegistry`, view `resources/views/reporting/reports/**`, sidebar, RoleSeeder + test hak, kontrak Fase 1, `LandingRoute`, dan laporan R1/R3/R4/R5.
- Sunyotok: `Reporting/Reports/{R2,R6,R7,R8,R9}` beserta query dan test-nya.
- Commit di branch masing-masing boleh. **Jangan merge ke main**; Narto yang merge.

## Keputusan lanjutan (setelah jeda)

1. **Baris total di export Excel:** label "Total" di kolom pertama selalu ditulis sebagai **teks**, apa pun tipe kolomnya. Sebelumnya laporan yang kolom pertamanya bertipe Date menghasilkan error 500. Handoko memperbaikinya di `ReportExport`, dengan test memakai fixture yang kolom pertamanya bertipe Date.
2. **R7 tidak memakai filter periode.** Filternya hanya klien dan `as_of_date`. Filter periode bawaan (bulan ini) bisa menyembunyikan piutang lama, jadi "periode tanggal invoice (opsional)" di definisi R7 dihapus.
3. **Ringkasan tambahan:** interface `Report` mendapat method opsional `summaries(ReportCriteria): list<ReportSummary>`, masing-masing berisi judul ditambah baris label → nilai dengan tipe kolom. Ringkasan ditampilkan di bawah baris total, di layar dan di kedua jenis export. Handoko membuat infrastrukturnya, dan Sunyotok memakainya untuk subtotal per metode R8.
