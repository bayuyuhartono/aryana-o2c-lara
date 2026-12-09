Verdict: PASS

# QA Fase 11 — Hardening & Rilis

Yono, branch `phase-11-integration`, HEAD `a1848cf`. **0 blocker / 0 major / 4 minor** (+2 nit).

## Perintah dan output

- `DB_DATABASE=acm_o2c_test_yono php artisan test --parallel --processes=2 --compact` → 1227 test lulus, 5063 assertion.
- `DB_DATABASE=acm_o2c_test_yono php artisan test --group=concurrency --compact` → 5 test lulus, 53 assertion.

| Skenario | Hasil |
|---|---|
| Q1 | PASS dengan 1 LEMAH (minor). Sampel 8 baris: #1 harga manual, #2 sync harga+BOM saat issue PO, #3 revisi PO, #6 issue PO, #8 verify, #11 status invoice/PO mengikuti pembayaran, #10 void pembayaran, #14 void invoice. `expectAuditTrail` meng-assert causer, waktu, lama, dan baru dengan benar. #1, #2, #8, #10, #11, dan void invoice (status lama→baru, `void_reason`, `voided_at`) kuat. Efek berantai void invoice (SJ kembali Uninvoiced, qty tertagih) diuji di `INVAcc V7` dan `INV`. **LEMAH #3:** test revisi PO hanya meng-assert `old` ≠ `attributes` dan `reason`, bukan isi lama/baru yang spesifik (qty 10 → 20). |
| Q2 | PASS. C1–C5 memeriksa invarian di DB, bukan sekadar "tanpa exception": C1 nomor `PO-…/001..004` persis dan `last_number=4`; C2 Σ qty SJ Issued = 6 ≤ 10, tepat satu SJ Issued, pesan penolakan spesifik; C3 hanya satu Verified, `paid_amount=700.000 ≤ amount_due`, satu nomor KW; C4 satu invoice Issued dan satu relasi SJ aktif; C5 hasil harus salah satu dari `[7,10,0]` atau `[0,6,1]`. Prosesnya benar-benar paralel: 2–4 proses PHP terpisah, DB berkomitmen (bukan transaksi test), dan tiap worker menunggu `start_at` bersama. Perbaikan **`GenerateDocumentNumber`** benar: satu `INSERT … ON DUPLICATE KEY UPDATE` mengunci baris counter, lalu baca terkunci dalam transaksi yang sama. **`TransitionPayment`** benar: urutan lock PO → invoice → payment sama dengan `TransitionInvoice` (PO → SJ → invoice), total verified dibaca setelah lock, dan PO dibaca di luar transaksi supaya snapshot REPEATABLE READ tidak basi. Belum dibuktikan bahwa test C1/C3 gagal tanpa perbaikan (tidak mengubah kode). |
| Q3 | PASS. Lokal (DB sudah migrasi+seed): semua OK, exit 0. `APP_ENV=production APP_DEBUG=true APP_URL=http://x`: GAGAL pada `APP_DEBUG`, `APP_URL`, dan `SUPER_ADMIN_PASSWORD`, exit 1. Produksi dengan env benar (debug false, URL https, password terisi): exit 0. DB belum ada → GAGAL pada koneksi, seed, dan role, sesuai harapan. |
| Q4 | PASS. `ProductionHardeningTest`: 403/404/419/500 berbahasa Indonesia, memakai tema, tombol "Kembali ke beranda", dan tidak membocorkan teks `SECRET` atau path; exception tak terduga menampilkan 500 tanpa pesan. `URL::forceHttps()` hanya saat `isProduction()` (diuji dua arah, termasuk `asset()` dan `route()`). Diverifikasi lewat kode dan test, tanpa browser. |
| Q5 | 3 minor (di bawah). Langkah dan urutan inti benar (clone → composer → .env → key → migrate → seed → storage:link → build aset → cache → izin → cron → preflight → login). |
| Q6 | PASS. QT sent → approved → Converted; PO draft → issued (`PO-ACM/2026/12/001`); SJ issued (PO `fully_delivered`); INV issued 4.000.000 (SJ `invoiced`); pembayaran pending → verified (`KW-…/001`); INV dan PO **closed**. Void berantai: pembayaran voided → INV dan PO kembali issued; INV voided → SJ `uninvoiced`; SJ voided → PO `not_delivered`; PO voided → QT kembali `approved`. Audit tercatat: created 7, updated 3, sent 1, approved 2, converted 1, issued 4, delivery_status_changed 2, closed 3, reopened 2, verified 1, voided 4. |

## Temuan

1. **Minor (deploy, B.13).** Panduan menyuruh menghapus `SUPER_ADMIN_PASSWORD` dari `.env` setelah login pertama, padahal preflight produksi GAGAL kalau nilainya kosong, dan prosedur update serta rollback menjalankan `app:preflight`. Setelah langkah itu, setiap update berhenti di preflight. Saran: ganti jadi "isi string acak" saja (kalimat itu sudah ada sebagai alternatif) atau buang opsi "hapus".
2. **Minor (deploy, update).** Prosedur update tidak punya `db:seed --force`, sedangkan `RoleSeeder` memakai `syncPermissions`, yang akan menimpa hak role yang diubah admin lewat UI. Akibatnya perubahan hak bawaan di rilis berikutnya (contoh: `report.print` untuk finance di Fase 10) tidak punya jalur aman ke produksi. Perlu keputusan Narto, lalu catat di panduan (seeder khusus yang hanya menambah permission, atau langkah manual).
3. **Minor (deploy, B.1–B.2).** Tidak ada langkah `php -v` lewat SSH sebelum `composer install`: PHP CLI di SSH bisa berbeda dari versi yang dipilih di hPanel, dan `which php` baru muncul di langkah cron. Tidak disebut juga cara `git clone` repo privat (deploy key atau token).
4. **Minor (test).** Baris audit #3 (revisi PO) LEMAH, lihat Q1.

Nit: (a) entri audit berantai (`closed`/`reopened` PO, `closed`/`issued` Invoice, `delivery_status_changed`) mengambil causer dari sesi login, bukan dari user yang dikirim ke Action; test H1 memakai `actingAs()`. Lewat HTTP tidak masalah, tetapi dari CLI/tinker causer kosong. (b) `C5` punya ternary dengan dua cabang identik (kode mati). Barrier concurrency berbasis waktu (`start_at` +4 detik): kalau boot worker lebih lama, balapan melemah tanpa test gagal.

DB sementara `acm_o2c_qa_yono` sudah di-DROP.

# Re-QA Fase 11 (sempit)

Yono, branch `phase-11-integration`, HEAD `64d9ae2`. **0 blocker / 0 major / 0 minor.** Keempat koreksi tertutup.

| Pemeriksaan | Hasil |
|---|---|
| (1) Panduan deploy | PASS. B.13: `SUPER_ADMIN_PASSWORD` tidak dikosongkan, diganti string acak (`openssl rand -base64 32`); tabel preflight selaras. `php -v` dan pemilihan binary PHP 8.5 sebelum `composer install`. `git clone` lewat deploy key read-only (tanpa write access) dengan `~/.ssh/config`. Update tanpa `db:seed`, dengan alasan (`syncPermissions` menimpa hak admin) dan jalur migration data; `db:seed` hanya instalasi pertama, termasuk di cadangan upload manual dan tabel preflight. |
| (2) Test audit revisi PO | PASS. Test H1 kini meng-assert causer, waktu, `reason` hanya di nilai baru, qty lama 10 → baru 20, harga satuan, dan harga material 10.000 → 15.000. Lulus (23 assertion). Total ada di snapshot revisi, diterima. |
| (3) Konkurensi | PASS. Barrier berbasis kesiapan: tiap worker menulis `ready-N`, test menunggu semua siap (batas 60 detik, gagal kalau ada yang tidak siap), lalu membuat file `go`. Ternary C5 diganti satu ekspresi. `--group=concurrency`: 5 test lulus, 58 assertion. |
| (4) Catatan causer berantai | PASS. Ada di `fase-11-matriks-audit.md` (sesi login, bukan user Action; kosong dari CLI/tinker; diterima). |
