# Brief QA — Fase 9 Dashboard

Untuk: Wardoyo (QA). Dari: Narto.

**Lokasi kode:** worktree `/Users/bayuyuhartono/Documents/works/arrauf/aryana-o2c-lara-fase9` (branch `phase-9-dashboard`). Jalankan semua perintah **dari folder itu**. Jangan mengubah kode.

**Acuan:** `docs/qa/fase-9-kontrak.md`, terutama definisi KPI yang mengikat.

## Perintah

```
DB_DATABASE=acm_o2c_test_wardoyo php artisan test --parallel --compact
vendor/bin/pint --test
```

Untuk eksplorasi, pakai database sementara `acm_o2c_qa`; hapus setelah selesai.

## Skenario

- **K1.** Setiap KPI hanya menghitung status yang ada di definisi kontrak. Siapkan satu dokumen per status, termasuk Draft dan Voided, lalu pastikan hanya yang sesuai yang terhitung. Hitung manual.
- **K2.** Batas tanggal inklusif. Dokumen di luar rentang tidak terhitung.
- **K3.** YoY: periode pembanding benar (termasuk rentang yang memuat 29 Februari), perubahan %, dan "—" kalau pembanding 0.
- **K4.** "Tagihan belum lunas" = Σ(`amount_due` − `paid_amount`) Issued dan PartiallyPaid. "Lewat jatuh tempo" hanya yang `due_date` < hari ini.
- **L1.** Halaman tujuan per role default, termasuk override revoke `dashboard.read`. User tanpa modul apa pun → halaman "Belum ada modul" (200). `/dashboard` tanpa hak → 403.
- **M1.** Filter rusak (array, tanggal tidak valid, `from` > `to`) → tidak 500.
- **Q1.** Jumlah query dibatasi (ada test).
- **T1.** Baca `tests/Feature/Reporting/*` dan tandai skenario di atas yang **LEMAH** atau belum diuji.

Browser: skip, Narto yang cek lewat render HTML.

## Laporan

Tulis ke `docs/qa/fase-9-hasil.md` di **repo utama** (`aryana-o2c-lara`), dengan format ringkas.
