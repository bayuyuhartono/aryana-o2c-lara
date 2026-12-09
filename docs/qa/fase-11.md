# Brief QA — Fase 11 Hardening & Rilis

Untuk: Yono. Dari: Narto. Ikuti aturan hemat token (handover bagian 9).

**Lokasi kode:** repo utama, branch **`phase-11-integration`** (sudah di-checkout). Jangan pindah branch dan jangan ubah kode.

**Acuan:**
- `docs/qa/fase-11-kontrak.md`
- `docs/qa/fase-11-matriks-audit.md`
- `docs/deploy-hostinger.md`

## Perintah (masing-masing sekali)

```
DB_DATABASE=acm_o2c_test_yono php artisan test --parallel --processes=2 --compact
DB_DATABASE=acm_o2c_test_yono php artisan test --group=concurrency --compact
```

**Batas CPU:** pakai `--processes=2`, bukan 3. Eksplorasi di DB sementara `acm_o2c_qa_yono` (DROP setelah selesai).

## Skenario

- **Q1. Matriks audit dan void.** Ambil sampel minimal 6 baris (termasuk sinkronisasi harga/BOM dari PO, verify pembayaran, dan void invoice). Pastikan test yang dirujuk ada dan benar-benar meng-assert causer, nilai lama, dan nilai baru (atau penolakan/efek berantai untuk void). Tandai **LEMAH** kalau tidak.
- **Q2. Konkurensi.** Baca `tests/Concurrency`. Apakah C1–C5 memeriksa **invarian di DB** (nomor unik, qty ≤ PO, total verified ≤ tagihan, satu invoice per SJ), bukan sekadar "tidak ada exception"? Apakah prosesnya benar-benar paralel (barrier)? Developer melaporkan dua race nyata (deadlock penomoran dan overpayment saat verify) yang sudah diperbaiki. Nilai perbaikannya: `GenerateDocumentNumber` dan `TransitionPayment`.
- **Q3. Preflight.** Jalankan `php artisan app:preflight` di lingkungan lokal, lalu dengan `APP_ENV=production APP_DEBUG=true APP_URL=http://x` (harus GAGAL di cek yang relevan, exit code ≠ 0).
- **Q4. Keamanan produksi.** Halaman error 403/404/419/500 berbahasa Indonesia dan tidak membocorkan detail. HTTPS dipaksa hanya di produksi. Cukup baca test-nya dan cek satu halaman lewat test render, tanpa browser.
- **Q5. Panduan deploy.** Baca `docs/deploy-hostinger.md` sebagai orang yang akan deploy lewat SSH. Tandai langkah yang hilang, salah urut, atau perintah yang salah. Konteksnya: Hostinger dengan PHP 8.5, MySQL, dan SSH.
- **Q6. E2E sekali** di `acm_o2c_qa_yono` lewat tinker atau Action: QT → PO → SJ → Invoice → Pembayaran (verify) → Closed, lalu void berantai dari bawah (pembayaran → invoice → SJ → PO). Cek status di tiap langkah dan pastikan audit log tercatat.

## Laporan

Tulis ke `docs/qa/fase-11-hasil.md` dengan format ringkas.
