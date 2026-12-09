Verdict: FAIL

# QA ulang Fase 8 — Cetak

Wardoyo (t11). Worktree `phase-8-printing`, HEAD `95c94e2`. **0 blocker / 0 major / 1 minor.**

| Pemeriksaan | Hasil |
|---|---|
| Urutan dan pelunasan kwitansi aktif | PASS. Presenter memakai `verified_at`, lalu `id` jika sama, menghitung pendahulu yang masih Verified, dan membandingkan kumulatif dengan `amount_due`. Test B diverifikasi sebelum A dengan waktu berbeda, test waktu sama, dan pengecualian cicilan void tersedia. |
| Posisi kwitansi void | FAIL (minor). `BuildReceiptPrintData.php:31` memakai filter Verified saat cetak ulang, termasuk untuk kwitansi Voided. Jika A dan B Verified berurutan, lalu A dan B sama-sama di-void, cetak ulang B menghitung nol pendahulu dan mengubah posisi asli 2 menjadi 1. Kontrak meminta posisi saat verifikasi tetap tersimpan untuk kwitansi void. Test yang ada hanya membatalkan satu pembayaran ketika pendahulunya masih Verified. Temuan berdasarkan pembacaan kode. |
| Label ganda | PASS. Kedua template memakai satu label “cicilan ke-n” atau “pelunasan”. Test memeriksa label dan absennya pengulangan. |
| Status cetak dan invoice Rp0 | PASS. Dataset menegaskan enum Issued, PartiallyPaid, dan Closed, lalu memeriksa HTML dan tipe PDF. Fixture Rp0 tanpa pajak memastikan “nol rupiah” tampil dan PPN/PPh tidak muncul di kedua template. |

Pembacaan kode dan test sesuai cakupan. `DB_DATABASE=acm_o2c_test_wardoyo php artisan test --parallel --compact` dari worktree exit 0, 938 test lulus dan 3.868 assertion.
