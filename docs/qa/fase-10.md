# Brief QA — Fase 10 Laporan & Export

Untuk: Jarwo (QA). Dari: Narto. Ikuti aturan hemat token (handover bagian 9).

**Lokasi kode:** repo utama, branch **`phase-10-integration`** (sudah di-checkout). **Jangan pindah branch** dan jangan mengubah kode.

**Acuan:** `docs/qa/fase-10-kontrak.md`. Baca bagian "Definisi laporan" dan "Keputusan lanjutan" saja.

## Perintah (sekali saja)

```
DB_DATABASE=acm_o2c_test_jarwo php artisan test --parallel --processes=3 --compact
```

**Batas CPU:** jangan memakai `--parallel` tanpa `--processes=3`. Selebihnya jalankan file test tertentu tanpa `--parallel`. Eksplorasi pakai DB sementara `acm_o2c_qa_jarwo` (DROP setelah selesai).

## Skenario

- **L1.** Baca test penerimaan `tests/Feature/Reporting/R*` dan `FinanceReportsTest`. Tandai **LEMAH** kalau definisi kontrak (status yang masuk atau tidak masuk, batas periode, total = Σ baris, YoY) tidak benar-benar diuji.
- **L2.** Hitung manual untuk **R4** (margin) dan **R7** (bucket aging di batas 30/31/60/61) pada data kecil di DB sementara, lalu cocokkan dengan output laporan.
- **L3.** R8: hanya pembayaran Verified yang tidak di-void, berdasarkan `payment_date`; ringkasan per metode = Σ baris per metode.
- **L4.** Export xlsx dan pdf untuk 2 laporan pilihanmu: angka xlsx numerik, ada baris total, label "Total" berupa teks.
- **L5.** Akses: `report.read` untuk melihat, `report.print` untuk export (finance dan management bisa export; sales dan ppic tidak). Tanpa hak → 403.
- **L6.** Eksplorasi bebas, **maksimal 2 percobaan**, prioritas: filter rusak (array atau tanggal tidak valid → tidak 500) dan laporan dengan data kosong.

Browser: skip.

## Laporan

Tulis ke `docs/qa/fase-10-hasil.md` dengan format ringkas.
