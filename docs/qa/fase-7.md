# Brief QA — Fase 7 Pembayaran, Closing & Kwitansi

Untuk: Wardoyo (QA). Dari: Narto. Developer menulis setiap skenario di sini sebagai test di `tests/Feature/Payment/PaymentAcceptanceTest.php`, dengan nama test berawalan ID skenario.

## Acuan

- `docs/qa/fase-7-kontrak.md` (mengikat);
- skill `o2c-transaction-document`;
- `docs/team.md`.

**Jangan mengubah kode.**

## Perintah

```
DB_DATABASE=acm_o2c_test_wardoyo php artisan test --parallel --compact
vendor/bin/pint --test
npm run build
```

Untuk eksplorasi manual, pakai database sementara `acm_o2c_qa`. Hapus setelah selesai.

## Data dasar

- PO dengan item A qty 2 dan diskon 0.
- SJ1: A 1. SJ2: A 1.
- INV1 (SJ1) dengan `amount_due` X1, dan INV2 (SJ2) dengan `amount_due` X2.

## Skenario

- **P1.** Bayar INV1 sebesar 40% dari X1 → Pending. Sisa yang bisa dicatat berkurang. Verify → nomor `KW-ACM/YYYY/MM/XXX` (bulan mengikuti tanggal bayar), INV1 menjadi PartiallyPaid.
- **P2.** Bayar sisa INV1 → Verified → INV1 Closed ("Lunas (Closed)"). Pembayaran berikutnya ke INV1 ditolak.
- **P3.** Nominal lebih dari sisa → ditolak saat input. Dua Pending yang totalnya melebihi sisa → Pending kedua ditolak.
- **P4.** Pending yang dipaksa melebihi sisa (lewat tinker atau factory) → verify ditolak, dan nomor KW tidak terpakai.
- **P5.** Reject Pending (alasan wajib) → tanpa KW, dan sisa kembali seperti semula.
- **P6.** INV2 lunas → PO **Closed**, karena semua terkirim, semua tertagih, dan semua lunas.
- **P7.** Void pembayaran INV2 → INV2 kembali PartiallyPaid atau Issued, PO kembali **Issued**, dan nomor KW lama tidak dipakai ulang oleh verifikasi berikutnya.
- **P8.** PO dengan sisa kirim, tetapi semua invoice-nya lunas → PO tetap Issued. SJ terbit tapi belum tertagih → tetap Issued.
- **P9.** Void INV1 yang punya pembayaran Verified → ditolak. Setelah pembayaran di-void → void INV1 boleh, dan `open_invoice_count` di PO berubah.
- **P10.** PO Closed → revisi, void, buat SJ, dan buat invoice semuanya ditolak.
- **P11.** Pembayaran untuk invoice Draft atau Voided → ditolak.
- **P12.** `Terbilang::rupiah(1250500)` → "satu juta dua ratus lima puluh ribu lima ratus rupiah". Untuk 1000 → "seribu rupiah".
- **A1.** `finance`: semua aksi pembayaran. `sales` dan `management`: hanya baca. `ppic`: 403. User tanpa hak: 403 di semua route, termasuk `invoices/{invoice}/payments/create`.
- **M1.** Nilai array, nominal desimal ("1.5"), nominal negatif, dan `method` yang tidak valid → 422 atau render ulang, tidak pernah 500.

## Catatan PM (jangan dilaporkan sebagai bug)

- Tombol cetak kwitansi baru ada di Fase 8.
- Event sengaja tidak after-commit (pola Fase 5–6).
- Output terbilang berbahasa Indonesia; itu pengecualian yang disetujui.

## Laporan

Tulis ke `docs/qa/fase-7-hasil.md`.
