Verdict: PASS

# Hasil QA ulang Fase 4 — Purchase Order

Wardoyo (t11). **0 blocker / 0 major / 0 minor.** Temuan #1 di `fase-4-hasil-1.md` ditutup. Acuan: “Koreksi setelah QA #1” dalam `fase-4-kontrak.md`.

| Kasus | Hasil | Bukti dari action Issue sebagai PPIC |
|---|---|---|
| (a) Konflik BOM produk sama | PASS | Kedua item dicentang. BOM pertama tetap 2 dan kedua diubah ke 3. Validasi menolak issue. PO tetap Draft, nomor null, counter tetap, template tetap 2, harga master Rp10.000 dan riwayat harga tetap. |
| (b) BOM akhir identik, satu berubah dari baseline | PASS | BOM keduanya 3, dengan baseline masing-masing 3 dan 2. PO terbit dengan nomor berakhiran 001 dan template berubah dari 2 ke 3. |
| (c) Item produk sama tanpa centang | PASS | Item tanpa centang tetap bertakaran 2 dengan harga edit Rp99.000. Item tercentang ber-BOM 3 berhasil disinkronkan dan PO terbit dengan nomor berakhiran 002. Harga master tetap Rp10.000. |
| (d) Konflik harga lintas produk | PASS | Dua produk mengusulkan Rp11.000 dan Rp12.000 untuk material yang sama. Issue ditolak. PO tetap Draft, nomor null, counter, template, harga master, dan riwayat harga tetap. |

| Perintah | Hasil |
|---|---|
| `DB_DATABASE=acm_o2c_test_wardoyo php artisan test --parallel --compact` | Exit 0, 594 test lulus, 2.537 assertion, 38.603 ms. |
| `vendor/bin/pint --test` | Exit 0, `result: passed`. |
| `migrate:fresh --seed` dan empat percobaan via `php artisan tinker` | Exit 0 pada MySQL sementara `acm_o2c_qa`. Keempat percobaan lulus. |
| `DROP DATABASE acm_o2c_qa` | Exit 0. Pemeriksaan `information_schema` mengembalikan 0 schema QA. |

S6 sesuai keputusan PM. Server membatalkan centang dari sales, sehingga tidak ada temuan. Cakupan ulang terbatas pada empat skenario action. Perubahan repo oleh QA hanya laporan ini.
