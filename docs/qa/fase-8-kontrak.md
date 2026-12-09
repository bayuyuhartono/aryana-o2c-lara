# Kontrak Fase 8 — Cetak (Surat Jalan, Invoice, Kwitansi)

Ditetapkan oleh Narto, 2026-12-09.

**Acuan:**
- PRD §5.2;
- keputusan #10 (dokumen void);
- skill `o2c-transaction-document`, `daisyui-blade`.

**Developer:** Sunyotok. Dikerjakan di worktree `../aryana-o2c-lara-fase8`, branch `phase-8-printing`. Fase 9 berjalan **paralel** oleh Handoko di worktree lain.

## Ruang lingkup

Tiga dokumen, masing-masing punya **dua mode**:

| Dokumen | Syarat bisa dicetak | Permission |
|---|---|---|
| Surat Jalan | Issued atau Voided | `delivery.print` |
| Invoice | Issued, PartiallyPaid, Closed, atau Voided | `invoice.print` |
| Kwitansi (per pembayaran) | Verified atau Voided | `payment.print` |

- Draft, Pending, dan Rejected **tidak bisa dicetak** (404 atau 403, dan tombolnya tidak tampil).
- Dokumen **Voided** tetap bisa dicetak, dengan penanda besar "DIBATALKAN" dan alasannya, untuk arsip.

## Route

Milik domain masing-masing:

- `delivery-notes/{deliveryNote}/print?mode=dot-matrix|a4`
- `invoices/{invoice}/print?mode=...`
- `payments/{payment}/receipt?mode=...`

Default `mode=dot-matrix`. Mode yang tidak valid → 422 atau ke default, tidak pernah 500.

## Mode Dot Matrix (continuous form)

- Halaman HTML tanpa layout aplikasi (tanpa sidebar), otomatis membuka `window.print()`, dengan tombol "Cetak" dan "Kembali" yang **disembunyikan saat print**.
- CSS **modular** di satu file `resources/css/print/dot-matrix.css` (entry Vite sendiri), berbasis variabel:
  - `--paper-width: 9.5in`, `--paper-height: 5.5in`;
  - margin, `--font-size`, dan `--line-height`.
- `@page { size: var(...) }` tidak didukung semua browser, jadi tulis ukuran langsung di `@page` dan beri komentar bahwa ukurannya diubah di satu tempat itu.
- Font monospace (`"Courier New", Consolas, monospace`), tanpa background, tanpa shading, dan tanpa gambar berat; garis tabel tipis 1px solid hitam.
- Dokumen yang lebih dari satu halaman: `thead` diulang di setiap halaman (`display: table-header-group`), dan baris tidak terpotong di tengah (`break-inside: avoid`).

## Mode A4 PDF

- Memakai `barryvdh/laravel-dompdf`, A4 portrait, nama file `SJ-ACM-2026-12-001.pdf` (garis miring diganti tanda hubung).
- Ditampilkan **inline** di browser (stream), bukan diunduh otomatis.
- Layout standar dan rapi; boleh memakai font sans DejaVu bawaan dompdf.
- View Blade **terpisah** dari mode dot matrix, tetapi data disiapkan oleh satu presenter atau action per dokumen (misalnya `BuildInvoicePrintData`), supaya isi kedua mode identik.

## Isi dokumen

**Kop perusahaan (semua dokumen):**
- nama, alamat, telepon, email, dan NPWP dari `config/company.php` (nilai dari `.env`: `COMPANY_NAME`, `COMPANY_ADDRESS`, `COMPANY_PHONE`, `COMPANY_EMAIL`, `COMPANY_NPWP`, `COMPANY_BANK_ACCOUNTS`). Isi `.env.example` dengan placeholder;
- **logo tidak dipakai di dot matrix.** Di A4 opsional, kalau `COMPANY_LOGO_PATH` diisi.
- *Data perusahaan perlu dikonfirmasi ke klien.*

**Surat Jalan:**
- nomor, tanggal, nomor PO, nomor PO klien;
- klien dan alamat kirim dari **snapshot**;
- kendaraan, sopir, penerima;
- tabel no, kode, nama produk, qty, dan catatan, **tanpa harga**;
- kotak tanda tangan: Pengirim, Sopir, Penerima (nama dan tanggal).

**Invoice:**
- nomor, tanggal, jatuh tempo, nomor PO, nomor PO klien, dan daftar nomor SJ;
- klien, NPWP, dan alamat tagih dari snapshot;
- tabel item (no, produk, qty, harga, jumlah);
- subtotal, diskon, DPP, PPN (tarif), total; PPh 23 (tarif) sebagai pengurang; dan **Jumlah yang harus dibayar**;
- **terbilang** dari jumlah yang harus dibayar;
- rekening bank dari config;
- tanda tangan.

**Kwitansi:**
- nomor KW, tanggal bayar;
- "Telah terima dari" (klien dari snapshot invoice);
- "Uang sejumlah" (terbilang, memakai helper `Terbilang` dari Fase 7);
- "Untuk pembayaran" (nomor invoice, nomor PO, dan "cicilan ke-n" kalau bukan pelunasan pertama; cukup sebutkan pelunasan atau sebagian);
- nominal dalam angka, metode, referensi;
- tanda tangan penerima.

Format angka Indonesia (`1.250.500`) dan tanggal `09/12/2026` (atau `9 Desember 2026` untuk A4).

## UI

- Di detail SJ, invoice, dan pembayaran: dropdown atau dua tombol "Cetak Dot Matrix" dan "Cetak PDF (A4)", hanya kalau statusnya bisa dicetak dan user punya hak `print`.
- Hapus placeholder kwitansi dari Fase 7 kalau ada.

## Test

- Per dokumen dan mode:
  - 200 dengan `content-type` yang benar (HTML atau `application/pdf`);
  - isi yang penting ada: nomor, total, terbilang, dan, untuk SJ, **tidak ada harga**.
- Status yang tidak bisa dicetak → ditolak. Voided → ada penanda "DIBATALKAN".
- Permission `print` per role, sesuai kontrak Fase 1: siapa yang punya `delivery.print`, `invoice.print`, dan `payment.print`. Cek RoleSeeder; **jangan mengubah hak role** tanpa tanya Narto.
- Mode tidak valid dan input rusak → tidak 500.
- Presenter: angka invoice di data cetak sama persis dengan kolom invoice.
- Test di MySQL dengan DB lo sendiri.

## Aturan kerja paralel

- **Hanya ubah file di domain Delivery, Invoice, Payment, dan Shared (print), `resources/css/print/`, `config/company.php`, `.env.example`, dan `vite.config.js`.** Jangan menyentuh `app/Domains/Reporting`, sidebar, atau `resources/views/dashboard*`; itu wilayah Handoko.
- `lang/id.json` root: **jangan diubah**. Teks baru masuk ke lang domain masing-masing. Kalau memang butuh kata umum baru, tanya Narto.
- `bootstrap/providers.php`: tidak perlu diubah di fase ini.
- Commit di branch `phase-8-printing` **boleh** (supaya merge rapi), tapi **jangan merge ke main**. Narto yang merge.

## Keputusan setelah review parsial

- Hak print **tetap mengikuti RoleSeeder**: `delivery.print` untuk ppic, `invoice.print` dan `payment.print` untuk finance (super-admin punya semua). Kalau klien ingin role lain ikut mencetak, cukup ubah matriks role atau override per user di aplikasi.
- Bug lintas fase: key JSON global `Quantity` diterjemahkan "Takaran" oleh lang Product, sehingga layar QT, PO, SJ, dan invoice ikut menampilkan "Takaran". Narto yang memperbaikinya di main setelah merge Fase 8 dan 9.

## Koreksi setelah QA #1: urutan pembayaran di kwitansi

- Urutan "pembayaran ke-n" dan status "pelunasan" mengikuti **urutan verifikasi** (`verified_at`, lalu `id` sebagai penentu kalau sama), bukan urutan pencatatan.
- Yang dihitung hanya pembayaran Verified yang tidak di-void. Kwitansi untuk pembayaran yang sudah di-void memakai posisi saat pembayaran itu diverifikasi, dengan penanda DIBATALKAN.
- Sebuah kwitansi disebut **pelunasan** kalau jumlah kumulatif sampai dengan pembayaran itu (menurut urutan verifikasi) ≥ `amount_due`. Selain itu, kwitansi disebut **pembayaran sebagian**.

## Koreksi setelah QA #2: kwitansi adalah dokumen historis

Menggantikan aturan pengurutan di koreksi QA #1. Isi kwitansi **tidak boleh berubah** saat dicetak ulang. Posisi "cicilan ke-n" dan status pelunasan dihitung **pada saat pembayaran itu diverifikasi**, untuk kwitansi aktif maupun yang sudah di-void:

- Pendahulu adalah pembayaran invoice yang sama dengan (`verified_at`, `id`) lebih awal, **dan** belum di-void pada saat itu (`voided_at` kosong atau `voided_at` > `verified_at` pembayaran ini).
- n = jumlah pendahulu + 1. Kwitansi disebut pelunasan kalau Σ pendahulu + `amount` ≥ `amount_due`.
- Konsekuensi yang diterima: kalau pembayaran tengah di-void setelah pelunasan lalu ada pembayaran baru, bisa muncul dua kwitansi dengan "cicilan ke-n" yang sama. Kwitansi yang di-void bertanda DIBATALKAN, dan nomor KW tetap unik.
