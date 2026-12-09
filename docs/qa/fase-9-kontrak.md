# Kontrak Fase 9 — Dashboard

Ditetapkan oleh Narto, 2026-12-09.

**Acuan:**
- PRD §5.3 dan §5.5;
- catatan plan Fase 9 (halaman tujuan untuk user tanpa `dashboard.read`);
- skill `domain-modular`, `daisyui-blade`, `tailwindcss-development`, `laravel-best-practices`.

**Developer:** Handoko. Dikerjakan di worktree `../aryana-o2c-lara-fase9`, branch `phase-9-dashboard`. Fase 8 berjalan paralel oleh Sunyotok.

**Domain:** `app/Domains/Reporting`, yang sudah berisi `DashboardController` placeholder. Reporting boleh **membaca** model semua domain (query agregat, read-only), tetapi **tidak pernah menulis**.

## Akses dan halaman tujuan

- Route `dashboard` wajib `can:dashboard.read`.
- `/` dan redirect setelah login → **`LandingRoute`** (helper atau action di Reporting):
  - user dengan `dashboard.read` → dashboard;
  - selain itu → halaman index **pertama** yang bisa dibaca user, dengan urutan: quotation, purchase_order, delivery, invoice, payment, customer, product, material, report, user;
  - kalau tidak ada sama sekali → halaman sederhana "Belum ada modul yang bisa Anda akses. Hubungi administrator." (200, bukan 403).
- Sidebar: link Dashboard hanya tampil untuk pemegang `dashboard.read` (cek apa yang sudah ada).

## Filter

- Rentang tanggal bebas `from`/`to`. Default: awal bulan ini sampai hari ini (WIB).
- Validasi: `from` ≤ `to`, format tanggal, dan rentang tidak dibatasi. Input rusak → error validasi, tidak 500.
- Toggle **"Bandingkan dengan tahun lalu (YoY)"**: periode yang sama digeser −1 tahun (29 Feb → 28 Feb). Setiap KPI menampilkan nilai pembanding dan perubahan % (kalau pembanding 0 → tampilkan "—", bukan pembagian dengan nol).
- Semua KPI difilter berdasarkan **`document_date`** dokumen masing-masing.

## KPI (definisi mengikat)

Semua nilai rupiah dijumlahkan di database (SUM), tanpa float.

| KPI | Definisi |
|---|---|
| Total nilai Quotation | Σ `grand_total` QT berstatus Sent, Approved, Converted, Rejected, atau Expired (semua yang pernah dikirim; **bukan** Draft atau Voided), beserta jumlah dokumennya. |
| PO aktif | Jumlah dan Σ `grand_total` PO berstatus **Issued** (belum Closed, bukan Draft atau Voided). |
| Barang terkirim vs sisa | Untuk PO berstatus Issued atau Closed: Σ `delivered_quantity` dan Σ (`quantity` − `delivered_quantity`) dari itemnya. Tampilkan sebagai angka dan progress bar. |
| Total tagihan belum lunas | Σ (`amount_due` − `paid_amount`) invoice berstatus Issued atau PartiallyPaid, beserta jumlah invoicenya. Tampilkan juga jumlah yang **lewat jatuh tempo** (`due_date` < hari ini). |
| Total pendapatan lunas | Σ `amount_due` invoice **Closed**. *Definisi alternatif berbasis kas (pembayaran Verified per tanggal bayar) masuk ke laporan Cash Collection di Fase 10.* |

## Pipeline

Jumlah dokumen pada periode (berdasarkan `document_date`):
- QT terkirim (definisi sama dengan KPI);
- PO terbit (Issued + Closed);
- SJ terbit (Issued);
- Invoice terbit (Issued, PartiallyPaid, Closed);
- PO Closed.

Tampilkan sebagai deretan tahap dengan panah atau progress (daisyUI `steps` atau `stats`). **Tanpa library chart baru**; menambah dependency butuh persetujuan user. Bar sederhana dengan CSS atau daisyUI `progress` sudah cukup.

## Implementasi

- Satu query class per KPI, atau satu `DashboardMetrics` dengan method per KPI. Masing-masing menerima `DateRange` (value object) dan mengembalikan DTO sederhana.
- Controller hanya merakit data. Tidak ada query di Blade.
- Jumlah query per request kecil dan tetap, tanpa N+1. Ada test yang membatasi jumlah query, misalnya ≤ 15.
- Angka diformat `Rp 1.250.500`.

## Test

- Data seed per status untuk setiap KPI. Dokumen yang **tidak** masuk definisi (Draft, Voided, di luar rentang) memang tidak terhitung.
- Batas rentang inklusif (`from` dan `to`).
- YoY: periode pembanding benar (termasuk 29 Februari), perubahan %, dan pembanding 0.
- Halaman tujuan: setiap role default (sales, ppic, finance, management, super-admin) dan user tanpa hak sama sekali; termasuk role yang `dashboard.read`-nya di-revoke lewat override.
- 403 untuk akses langsung ke `/dashboard` tanpa hak.
- Input filter rusak (array, tanggal tidak valid, `from` > `to`) → tidak 500.
- Batas jumlah query.
- Test di MySQL: `DB_DATABASE=acm_o2c_test_handoko php artisan test --parallel --compact`.

## Aturan kerja paralel

- **Hanya ubah:**
  - `app/Domains/Reporting/**`;
  - `resources/views/dashboard*` atau `resources/views/reporting/**`;
  - redirect setelah login (cek di mana diatur: `bootstrap/app.php`, `routes/web.php`, atau controller auth; ubah seminimal mungkin);
  - sidebar, hanya untuk link dashboard.

  Jangan menyentuh domain Delivery, Invoice, Payment, atau CSS print; itu wilayah Sunyotok.
- `lang/id.json` root: **jangan diubah**. Teks baru masuk ke `app/Domains/Reporting/lang/id.json`.
- Commit di branch `phase-9-dashboard` boleh, tapi **jangan merge ke main**. Narto yang merge.
