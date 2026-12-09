Verdict: PASS

# QA ulang Fase 8

Wardoyo (t11). HEAD `d99c08e`. Temuan kwitansi historis ditutup pada pembacaan kode dan test. `BuildReceiptPrintData` memakai pendahulu invoice yang sama berdasarkan `(verified_at, id)` dan hanya memasukkan yang `voided_at` kosong atau sesudah waktu verifikasi kwitansi. Posisi dihitung dari jumlah pendahulu + 1 dan label pelunasan dari jumlah kumulatif ≥ `amount_due`. Test mencakup dua pembayaran yang kemudian sama-sama void, void sebelum verifikasi berikutnya, dan cetak ulang sesudah pendahulu di-void. Penggantian test lama mengikuti keputusan PM.

**0 blocker / 0 major / 0 minor.** Suite MySQL `DB_DATABASE=acm_o2c_test_wardoyo php artisan test --parallel --compact` dari worktree exit 0, 941 test lulus dan 3.880 assertion.
