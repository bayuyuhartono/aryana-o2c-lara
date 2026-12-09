# Brief QA — Fase 8 Cetak

Untuk: Wardoyo (QA). Dari: Narto.

**Lokasi kode:** worktree `/Users/bayuyuhartono/Documents/works/arrauf/aryana-o2c-lara-fase8` (branch `phase-8-printing`). Jalankan semua perintah **dari folder itu**. Jangan mengubah kode.

**Acuan:** `docs/qa/fase-8-kontrak.md`, termasuk bagian "Keputusan setelah review parsial", dan PRD §5.2.

## Perintah

```
DB_DATABASE=acm_o2c_test_wardoyo php artisan test --parallel --compact
vendor/bin/pint --test
npm run build
```

Untuk eksplorasi, pakai database sementara `acm_o2c_qa`; hapus setelah selesai.

## Skenario

- **C1.** Isi cetak sesuai kontrak per dokumen:
  - SJ: tanpa harga, ada tanda tangan;
  - invoice: rincian pajak, jumlah yang harus dibayar, terbilang, dan rekening;
  - kwitansi: terbilang, invoice/PO, dan keterangan pelunasan atau sebagian.
- **C2.** Angka di cetakan invoice sama persis dengan kolom invoice, dan isi mode dot matrix sama dengan mode A4.
- **C3.** Status yang bisa dicetak: SJ Issued/Voided; invoice Issued/PartiallyPaid/Closed/Voided; kwitansi Verified/Voided. Status lain → ditolak, dan tombolnya tidak tampil. Voided → "DIBATALKAN" beserta alasannya.
- **C4.** Hak print per role sesuai RoleSeeder: `delivery.print` ppic; `invoice.print` dan `payment.print` finance. User lain → 403.
- **C5.** `mode` tidak valid atau berupa array → ke default, tidak 500. A4: `application/pdf` inline dengan nama file berformat `SJ-ACM-2026-12-001.pdf`.
- **C6.** CSS dot matrix: ukuran 9.5in × 5.5in diatur di satu tempat dengan variabel, font monospace, tanpa background, `thead` berulang, dan tombol tersembunyi saat print.
- **T1.** Baca test cetak, lalu tandai skenario yang **LEMAH**.

Browser dan printer fisik: skip. Narto yang mengecek render, dan printer fisik dicek bersama klien.

## Laporan

Tulis ke `docs/qa/fase-8-hasil.md` di **repo utama**, dengan format ringkas.
