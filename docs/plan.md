# Plan Development — ACM O2C & Production System v1.1

Disusun oleh Narto (PM), 2026-12-09. Acuan: [prd.md](prd.md) dan keputusan di [prd-review.md](prd-review.md) bagian 1.

## Cara kerja tiap fase

1. **Developer** mengerjakan satu fase. Sebelum menulis kode, developer wajib:
   - membaca `CLAUDE.md`, `AGENTS.md`, dan `.ai/rules` kalau ada;
   - memuat skill yang relevan: `domain-modular` (semua kode PHP di `app/`), `laravel-best-practices` (backend), `daisyui-blade` + `tailwindcss-development` (Blade/UI), `testing-best-practices` (test);
   - memakai `search-docs` (Laravel Boost) sebelum memakai API Laravel/package.
2. Developer menulis feature test (Pest) untuk tiap aturan bisnis di fase itu, lalu menjalankan `php artisan test --compact` dan `vendor/bin/pint --dirty --format agent`.
3. **QA** memeriksa fase itu: menjalankan seluruh test, membandingkan hasilnya dengan PRD + keputusan review + kriteria selesai di bawah, dan mengecek kepatuhan pada skill (struktur domain, daisyUI 5, konvensi test).
4. Kalau QA menemukan masalah, fase **dikembalikan ke developer** beserta daftar temuannya. Ulangi langkah 2–3 sampai QA menyatakan **PASS**.
5. Fase berikutnya baru dimulai setelah fase sebelumnya PASS. Fase dikerjakan berurutan karena saling bergantung.

## Formasi tim

Fase 3–7 dikerjakan **1 developer** (full-stack per dokumen). Fase 8–10 dikerjakan 2 developer, masing-masing di worktree terpisah. Lihat `docs/team.md`.

## Fase

### Fase 0 — Fondasi
- Install dependensi yang disetujui (`spatie/laravel-permission`, `spatie/laravel-activitylog`, `barryvdh/laravel-dompdf`, `maatwebsite/excel`).
- Tema daisyUI `acm` sesuai palet §5.5; layout aplikasi (sidebar, navbar, flash, komponen Blade bersama: tabel, form field, badge status, modal konfirmasi).
- Login/logout dibuat sendiri (tanpa starter kit), password di-hash, halaman setelah login = dashboard kosong.
- Domain `Shared`:
  - Penomoran dokumen `KODE-ACM/YYYY/MM/XXX`: tabel counter + row lock dalam transaksi, reset per bulan berdasarkan tanggal dokumen, nomor diberikan saat issue (keputusan #8).
  - Kalkulator diskon (nominal/persen), PPN, PPh 23, termasuk prorata berdasarkan nilai (keputusan #3).
  - Setting tarif pajak dengan tanggal berlaku (keputusan #4), nilai awal PPN 11% dan PPh 23 2%.
  - Audit log old/new value; helper format Rupiah.
- Seeder Super Admin.

**Selesai kalau:** login jalan, tema tampil, test penomoran (termasuk reset bulanan dan tidak dobel), test kalkulator pajak/diskon/prorata hijau.

### Fase 1 — Access (RBAC)
- Modul × aksi: create, read, update, delete, approve, print, plus permission khusus sinkronisasi master (keputusan #7).
- 5 role standar §2 + seeder; override permission per user (grant/revoke).
- CRUD user, halaman konfigurasi permission role dan per user; menu dan tombol mengikuti permission; policy di semua controller.

**Selesai kalau:** test akses ditolak/diizinkan per role dan per override hijau.

### Fase 2 — Master Data
- `Customer`: nama perusahaan, alamat kirim, alamat tagih, NPWP, PIC.
- `Material`: kode, nama, satuan, stok (informasi saja, keputusan #11), harga terkini + price history otomatis saat harga berubah.
- `Product`: kode, tipe, spesifikasi, harga jual standar, template BOM (material + takaran).

**Selesai kalau:** CRUD ketiganya jalan dengan validasi, price history tercatat, hapus diblokir kalau sudah dipakai dokumen.

### Fase 3 — Quotation
- Ikuti skill `o2c-transaction-document`.
- QA wajib memverifikasi tampilan pagination secara visual (dibawa dari Fase 2).
- Header + item multi-trolley (keputusan #1), termin, masa berlaku, checkbox Diskon/PPN/PPh 23 dengan tarif di-snapshot.
- Status Draft → Sent → Approved/Rejected/Expired; expired otomatis lewat scheduler; void.
- Konversi QT Approved ke PO tanpa input ulang.

### Fase 4 — Purchase Order
- PO dari QT atau input langsung; item + snapshot BOM per item ditarik dari template + harga material terkini.
- Edit BOM di PO; checkbox "Simpan ke Master Data" hanya untuk pemegang permission sinkronisasi, default tercentang; update material, template BOM, price history, audit log (keputusan #7).
- Revisi PO: versi `-REVn`, versi lama read-only, qty ≥ terkirim, harga item terkunci kalau sudah ada invoice, wajib alasan (keputusan #6).
- Status pengiriman (Partially/Fully Delivered) dan Closed; void.

### Fase 5 — Surat Jalan
- SJ dari PO aktif, multi-SJ per PO, sisa qty otomatis, tolak qty melebihi sisa.
- Update status pengiriman PO lewat event; void SJ mengembalikan sisa qty (keputusan #10).

### Fase 6 — Invoice
- Invoice dari satu/beberapa SJ dari PO yang sama, SJ ditagih utuh (keputusan #12).
- Diskon diprorata berdasarkan nilai, selisih pembulatan di invoice terakhir; pajak mewarisi PO dan terkunci (keputusan #3).
- Status Draft → Issued → Partially Paid → Closed + Void (keputusan #2); jatuh tempo dari termin; void mengembalikan SJ jadi Uninvoiced.
- Perlu diputuskan di awal fase: cara menghitung share diskon untuk invoice pengganti setelah invoice di tengah di-void, supaya total diskon tetap pas (catatan sunyotok, Fase 0).

### Fase 7 — Pembayaran, Closing & Kwitansi
- Pembayaran Pending → Verified/Rejected, maksimal = sisa tagihan (keputusan #5).
- Satu nomor KW per pembayaran Verified.
- Invoice Closed saat lunas; PO Closed saat Fully Delivered dan seluruh invoice Closed (event).

### Fase 8 — Cetak
- Layout cetak terpisah untuk SJ, Invoice, Kwitansi.
- Mode Dot Matrix: `@page 9.5in × 5.5in`, monospace, tanpa background, CSS modular.
- Mode A4 PDF (dompdf). Tombol cetak mengikuti permission print.

### Fase 9 — Dashboard
- Tentukan halaman tujuan setelah login untuk user tanpa `dashboard.read` (sampai fase ini dashboard hanya `auth`).
- KPI cards §5.3, pipeline Quote → PO → SJ → Invoice → Closed, filter tanggal bebas + perbandingan YoY.

### Fase 10 — Laporan & Export
- 10 laporan §5.4 dengan filter tanggal, YoY, klien, tipe trolley, status; export Excel dan PDF.
- Index tanggal/status/FK sudah ada sejak migration; query diuji juga di MySQL.
- **Bawaan dari kalibrasi Jarwo — SELESAI (QA ulang PASS 2026-12-09):** void invoice yang masih punya pembayaran Pending lolos, sehingga pembayaran Pending menjadi yatim (detail di `docs/qa/kalibrasi-jarwo-hasil.md`). Aturan: void invoice ditolak kalau ada pembayaran Pending (kolom `pending_payment_count` milik Invoice diisi lewat event dari Payment, mengikuti pola Fase 7). Verify dan edit pembayaran juga ditolak kalau invoicenya bukan Issued/PartiallyPaid.

### Fase 11 — Hardening & Rilis
- Cek cakupan audit log (§6) dan aturan void di semua dokumen.
- Seluruh test dijalankan di MySQL/MariaDB.
- Checklist deploy Hostinger: PHP 8.5, cron `schedule:run`, HTTPS, backup.

## Status

| Fase | Status | Catatan QA |
|---|---|---|
| 0 Fondasi | PASS | QA ulang: 85 test hijau. Satu minor (test warna tema) di-waive PM. Lihat docs/qa/fase-0-hasil.md. |
| 1 Access | PASS (a4c732c) | QA #1: 1 minor (input rusak → 500), sudah diperbaiki; QA ulang PASS tanpa temuan. |
| 2 Master Data | PASS | QA #1: 1 minor (key terjemahan duplikat), sudah diperbaiki; QA ulang PASS. Pagination belum dicek visual, dibawa ke QA Fase 3. |
| 3 Quotation | PASS | QA #1: 1 major (pembulatan diskon saat duplikat), 1 minor (checkbox rusak); diperbaiki, QA ulang PASS. Pagination visual Fase 2 juga terverifikasi. |
| 4 Purchase Order | PASS | QA #1: 1 major (konflik BOM produk sama saat sinkron); diperbaiki, QA ulang PASS. Sinkron master berbasis baseline, status QT Converted, revisi -REVn. |
| 5 Surat Jalan | PASS | QA #1: 1 minor (delivery_status tidak dihitung ulang saat revisi PO); diperbaiki, QA ulang PASS. Browser dicek Narto lewat render HTML. |
| 6 Invoice | PASS | QA #1: 1 minor (test penerimaan lemah) + celah clamp diskon saat revisi PO (dari eksplorasi QA); diperbaiki, QA ulang PASS. Diskon "menutup selisih" lulus 24 permutasi void. |
| 7 Pembayaran, Closing & Kwitansi | PASS | QA #1: 1 major (invoice Rp0 tidak bisa Closed); diperbaiki, QA ulang PASS. Closing PO/invoice dua arah, KW saat verify, helper Terbilang. |
| 8 Cetak | PASS | QA #1: 1 major (urutan pelunasan kwitansi) + 2 minor; QA #2: 1 minor (kwitansi historis); QA ulang PASS. Branch phase-8-printing di-merge. |
| 9 Dashboard | PASS | QA #1: 2 minor (intended redirect login, test lemah); QA #2: 1 minor (test batas K2); QA ulang PASS. Branch phase-9-dashboard di-merge. |
| 10 Laporan & Export | PASS | QA (Yono): 0 blocker/0 major/2 minor (deprecation null offset di filter, nama file export R7). Minor diperbaiki (plus bug angka 0 hilang di semua export xlsx), re-QA PASS. 9 laporan R1–R9, export xlsx/pdf, finance report.print. |
| 11 Hardening & Rilis | PASS | QA (Yono): 0 blocker/0 major/4 minor (panduan deploy, test audit revisi PO); diperbaiki, re-QA PASS. Matriks audit dan void, 2 race condition nyata diperbaiki (deadlock penomoran, overpayment saat verify), test konkurensi C1–C5 (grup terpisah), app:preflight, docs/deploy-hostinger.md. |
