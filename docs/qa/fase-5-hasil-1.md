Verdict: FAIL

# QA Fase 5 — Surat Jalan

Wardoyo (t11). **0 blocker / 0 major / 1 minor.** Acuan kontrak Fase 5 termasuk deviasi yang disetujui.

| # | Severity | Lokasi | Temuan |
|---|---|---|---|
| 1 | Minor | `app/Domains/PurchaseOrder/Actions/RevisePurchaseOrder.php:46` | Terbitkan SJ qty 10 untuk PO qty 10, lalu revisi qty PO menjadi 20. Aktual DB: qty 20, terkirim 10, status masih `fully_delivered`. Harapan: `partially_delivered` sesuai aturan status. Badge/filter PO bisa menyatakan pengiriman sudah lengkap saat masih ada sisa 10. |

| ID | Hasil | Bukti |
|---|---|---|
| D1 | PASS | A40 menerbitkan SJ-ACM/2026/12/001, detail PO menampilkan terkirim 40 dan sisa 60, status PartiallyDelivered. |
| D2 | PASS | A60 + B10 membuat total terkirim A100/B10, status FullyDelivered dan tombol buat SJ hilang. |
| D3 | PASS | POST JSON SJ ketiga ditolak 422. |
| D4 | PASS | Dua draft A10 berebut sisa 10. Pertama terbit 003, kedua ditolak per baris dengan nomor null dan counter tetap. SJ berikutnya 004. |
| D5 | PASS | HTTP simpan dan issue qty sisa+1 memberi error baris. |
| D6 | PASS | Baris 0 dibuang dan semua baris 0 ditolak. |
| D7 | PASS | Void SJ#1 oleh PPIC mengembalikan sisa 40 dan status PartiallyDelivered. Void SJ#2 mengosongkan total dan mengembalikan NotDelivered. Alasan kosong ditolak. |
| D8 | PASS | Invoiced menolak void dan mempertahankan qty terkirim. |
| D9 | PASS | Revisi qty di bawah terkirim dan void PO dengan SJ Issued ditolak. |
| D10 | PASS | Revisi menghapus B yang belum terkirim, FK draft menjadi null, issue ditolak dengan pesan item sudah tidak ada. |
| D11 | PASS | Draft/Voided tidak menampilkan tombol. GET create redirect dan POST store 422 untuk keduanya. |
| D12 | PASS | HTTP form/detail tanpa harga item. Snapshot nama klien dan alamat kirim awal tetap tampil setelah master berubah. |
| D13 | PASS | Audit issue/void SJ serta perubahan status PO lulus. |
| A1 | PASS | PPIC dapat baca, buat, edit, hapus draft, issue, dan void. |
| A2 | PASS | Sales, finance dan management mendapat 200 untuk index/detail dan 403 untuk seluruh route aksi. |
| A3 | PASS | Akun tanpa hak mendapat 403 di sembilan route, termasuk create dari PO. |
| M1 | PASS | Array header, item, qty, dan alasan menghasilkan 422 atau render ulang. ID item milik PO lain ditolak 422. |
| B1–B4 | SKIP | Narto memeriksa browser sesuai arahan. |

| Perintah | Output |
|---|---|
| `DB_DATABASE=acm_o2c_test_wardoyo php artisan test --parallel --compact` | Exit 0, 658 test, 2.746 assertion, 49.807 ms. |
| `vendor/bin/pint --test` | Exit 0, passed. |
| `npm run build` | Exit 0, build 409 ms. |
| `migrate:fresh --seed` dan `MasterDataDemoSeeder` di `acm_o2c_qa` | Exit 0, 23 migration. |
| `DB_DATABASE=acm_o2c_qa php artisan test --compact tests/Feature/Delivery` | Exit 0, 64 test, 209 assertion. Action/HTTP dilengkapi percobaan manual pada DB yang sama. |
| `DROP DATABASE acm_o2c_qa` | Exit 0, schema tersisa 0. |
