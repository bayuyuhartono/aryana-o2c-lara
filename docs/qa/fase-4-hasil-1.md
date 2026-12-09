Verdict: FAIL

# Hasil QA Fase 4 — Purchase Order

2026-12-09 · Wardoyo (t11) · HEAD `bde339f` dengan implementasi Fase 4 di working tree. **0 blocker / 1 major / 0 minor.** Acuan: brief, kontrak Fase 4 termasuk revisi baseline, skill dokumen transaksi O2C, dan aturan tim.

## Temuan

| # | Severity | Lokasi | Reproduksi dan dampak |
|---|---|---|---|
| 1 | Major | `app/Domains/PurchaseOrder/Actions/SyncPurchaseOrderToMasterData.php:65` | Sebagai PPIC, buat draft dengan dua item produk sama, dua checkbox sinkron aktif, dan takaran template 2. Pertahankan BOM item pertama dan ubah takaran item kedua ke 3. Issue seharusnya menolak dua BOM yang berbeda. Aktual: PO terbit dengan nomor `PO-ACM/2026/12/002` dan template master berubah ke 3. Item tanpa perubahan terhadap baseline dilewati sebelum pengecekan konflik, sehingga hanya BOM kedua dibandingkan. |

## Skenario

| ID | Hasil | Bukti |
|---|---|---|
| K1 | PASS | Konversi browser membuat Draft #4 dan QT menjadi Converted. Pemeriksaan HTTP/DB mengonfirmasi klien, produk, qty, harga, diskon 10,50%, kedua flag pajak, termin 14 hari beserta catatannya, dan BOM template tersalin. |
| K2 | PASS | POST JSON konversi ulang ditolak 422. |
| K3 | PASS | Void dan Reject pada QT Converted memberi pesan transisi ditolak. Status tetap Converted. |
| K4 | PASS | Sebagai sales, hapus draft konversi → QT Approved. Konversi lagi, issue lalu void PO → PO Voided dan QT Approved. |
| I1 | PASS | Chrome menerbitkan PO-ACM/2026/12/001. Snapshot klien terisi. HPP satu trolley = 720.000 + 900.000 + 320.000 + 36.000 + 19.200 + 95.000 + 63.000 + 35.000 = Rp2.188.200. Margin Rp5.250.000 − Rp2.188.200 = Rp3.061.800. Keduanya tampil sesuai. |
| I2 | PASS | Test action menolak klien/produk yang dinonaktifkan dan memastikan counter kosong. |
| S1 | PASS | Draft PPIC menyimpan harga Rp10.000. Harga master dinaikkan lewat action Ubah Harga ke Rp20.000. Issue tanpa edit mempertahankan master Rp20.000 dan snapshot Rp10.000. |
| S2 | PASS | PPIC mengubah harga ke Rp22.000 dengan centang aktif. Issue mengubah master dan mencatat history `purchase_order` dengan reference PO yang sama. |
| S3 | PASS | Issue PPIC mengubah takaran template dari 2 menjadi 3 untuk item yang dicentang. |
| S4 | PASS | Action yang dipakai editor produk mengubah template ke 6 setelah PPIC menyimpan draft bertakaran 5. Issue ditolak dengan pesan muat ulang dan nomor null. Simulasi submit tombol reload dengan BOM terkini lalu issue berhasil. Efek tombolnya diperiksa terpisah di B3. |
| S5 | PASS | Tanpa centang, perubahan BOM ke 7 dan harga ke Rp31.000 hanya berlaku di PO. Master tetap 6 dan Rp28.000. |
| S6 | FAIL pada pesan brief | POST sales dengan flag 1 dan harga Rp99.000 menyimpan flag false, PO terbit, master tetap Rp10.000. Info tidak tampil. Kontrak mengikat meminta info bila masih ada item tersimpan tercentang ketika diterbitkan atau direvisi oleh user tanpa hak. Kondisi itu lulus di suite. Perbedaan ekspektasi brief ini tidak dihitung sebagai bug produk. |
| S7 | FAIL | Dua item produk sama dengan BOM 2 dan 3 diterbitkan, lihat temuan #1. Dua produk berbeda dengan perubahan harga Rp11.000 dan Rp12.000 untuk material yang sama ditolak tanpa nomor. |
| S8 | PASS | Sesudah S2/S3, master diubah lagi ke Rp28.000 dan takaran 4. PO terbit tetap menyimpan Rp22.000 dan takaran 3. |
| R1 | PASS | Revisi qty di Chrome menampilkan -REV1 dan versi sebelumnya. SQL mengonfirmasi ID item sebelum/sesudah sama (1). |
| R2 | PASS | Test action menolak no-op dengan diskon 10 vs nilai DECIMAL 10.00. Revisi tetap 0 dan tanpa snapshot baru. |
| R3 | PASS | Dataset menolak qty di bawah delivered (3 < 4, setara batas 4 < 5 di brief) serta penghapusan item yang sudah delivered. |
| R4 | PASS | Dataset dengan invoiced > 0 menolak perubahan harga, diskon, dan flag pajak. |
| R5 | PASS | Alasan kosong ditolak di action dan kolom alasan wajib di form revisi. |
| R6 | PASS | Dataset delivered > 0 menolak void. |
| A1 | PASS | HTTP suite membuktikan PPIC dapat melihat dan mengedit BOM/revisi. Create, delete, dan void ditolak. |
| A2 | PASS | HTTP suite membuktikan finance dan management mendapat akses baca dan 403 saat menulis. |
| A3 | PASS | Akun tanpa hak mendapat 403 pada seluruh 14 route PO, termasuk GET dan POST `quotations/{quotation}/purchase-order`. |
| M1 | PASS | Suite menguji array header/item/BOM/checkbox dengan 422 JSON dan render ulang 200. HTTP QA mengonfirmasi reason revisi dan void berbentuk array sama-sama 422. |
| B1 | PASS | Chrome membuka/menutup panel BOM dan menambah lalu menghapus baris material kesembilan. |
| B2 | PASS | Memilih TRL-HD-01 mengisi harga Rp5.250.000 serta delapan material berikut takaran dan harga template. |
| B3 | PASS | Takaran Hollow diubah dari 6 ke 9. Tombol muat ulang mengembalikan 6. |
| B4 | PASS | Detail menampilkan HPP/margin. Setelah qty naik 1→2, riwayat membuka versi lama yang masih menampilkan qty 1, harga, material BOM, dan HPP Rp2.188.200. |
| B5 | PASS | Tombol Buat PO tampil pada Approved dan membuat draft. Setelah refresh, Lihat PO pada Converted membuka draft tersebut. |

## Perintah dan output

| Perintah | Output |
|---|---|
| `DB_DATABASE=acm_o2c_test_wardoyo php artisan test --parallel --compact` | Exit 0. 590 passed, 2.525 assertion, 35,383 detik. |
| `vendor/bin/pint --test` | Exit 0, `result: passed`. |
| `npm run build` | Exit 0, Vite 8.4.2, build 358 ms. Peringatan paket opsional Fontaine. |
| `migrate:fresh --seed` dan `db:seed --class=MasterDataDemoSeeder` | Exit 0 pada MySQL `acm_o2c_qa`. 21 migration selesai dan demo seeder selesai 121 ms. |
| `php artisan serve --host=127.0.0.1 --port=8124` | Berjalan dengan MySQL `acm_o2c_qa`. Skenario B1–B5 diperiksa di Chrome. |
| `DB_CONNECTION=mysql DB_DATABASE=acm_o2c_qa DB_URL= php artisan test --compact tests/Feature/PurchaseOrder` | Exit 0. 104 passed, 332 assertion, 53,748 detik. |
| `DROP DATABASE acm_o2c_qa` | Exit 0 setelah server dihentikan. Pemeriksaan `information_schema.schemata` mengembalikan 0 database QA. |

Pemeriksaan tambahan dijalankan lewat action/tinker serta kernel HTTP Laravel di `acm_o2c_qa`. Percobaan gabungan pertama berakhir setelah K4 karena harness salah mengakses relasi material. S6, M1, dan A3 berhasil diperiksa pada percobaan berikutnya. Satu-satunya perubahan repo oleh QA adalah laporan ini.
