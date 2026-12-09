# Kontrak Fase 11 — Hardening & Rilis

Disusun oleh Narto, 2026-12-09. Acuan: `docs/plan.md` Fase 11, PRD §6, dan prd-review keputusan #10 (void).

Fase ini tidak menambah fitur bisnis. Tujuannya: membuktikan aturan yang sudah ada (audit, void, konkurensi) dengan test, dan menyiapkan rilis ke Hostinger.

**Aturan CPU berlaku** (`docs/team.md`, bagian "Batas beban CPU"): selama kerja jalankan file test tanpa `--parallel`. Full suite harus minta giliran ke Narto.

## H — Handoko: audit trail, void, keamanan produksi

Worktree `../aryana-o2c-lara-fase11h`, branch `phase-11-audit-hardening`, DB `acm_o2c_fase11h`.

**H1. Matriks audit trail (PRD §6).** Buat `docs/qa/fase-11-matriks-audit.md` berisi tabel aksi krusial → nama test yang membuktikan entri activity log memuat **causer (user), waktu, nilai lama, dan nilai baru**. Minimal berisi:
- perubahan harga material: manual, dan otomatis dari PO (issue dan revisi);
- sinkronisasi BOM produk dari PO;
- revisi PO;
- issue SJ;
- perubahan status pembayaran: verify, reject, void;
- **void semua dokumen** (QT, PO, SJ, Invoice, Pembayaran), dengan alasan tersimpan;
- perubahan hak akses user/role, kalau sudah dicatat oleh `AccessAuditLogger`.

Kalau test-nya sudah ada, cukup rujuk. Kalau belum ada atau kurang (misalnya nilai lama tidak di-assert), **tambahkan test**. Kalau aksinya ternyata tidak mencatat log, **perbaiki kodenya**.

**H2. Matriks aturan void (keputusan #10).** Di file yang sama, buat tabel per dokumen dengan empat aspek: butuh permission approve modul, alasan wajib, ditolak kalau ada turunan aktif, dan efek berantai (void SJ mengembalikan sisa qty PO; void invoice membuat SJ kembali Uninvoiced; void pembayaran membuka kembali invoice dan PO). Setiap sel merujuk ke test; isi celah yang belum diuji.

**H3. Keamanan produksi.**
- Paksa HTTPS di produksi (`URL::forceHttps()` saat `app()->isProduction()`).
- Di `.env.example`, sediakan blok produksi yang dikomentari: `APP_ENV=production`, `APP_DEBUG=false`, `SESSION_SECURE_COOKIE=true`, `QUEUE_CONNECTION=sync`, dan `SUPER_ADMIN_PASSWORD=`.
- Halaman error 403/404/419/500 berbahasa Indonesia (lewat file lang) dengan tampilan daisyUI yang sederhana, tanpa membocorkan detail.
- Test: HTTPS dipaksa saat produksi, dan halaman error tampil berbahasa Indonesia.

## S — Sunyotok: test konkurensi MySQL dan preflight deploy

Worktree `../aryana-o2c-lara-fase11s`, branch `phase-11-concurrency-release`, DB `acm_o2c_fase11s`.

**S1. Test konkurensi nyata.**
- Taruh test di `tests/Concurrency`, dengan grup Pest `concurrency` yang **dikecualikan dari suite default** (lewat `phpunit.xml`). Cara menjalankannya: `php artisan test --group=concurrency`.
- Mekanisme:
  - test meng-commit data sungguhan ke DB khusus `<DB_DATABASE>_concurrency` (dibuat dan di-migrate oleh test itu sendiri, bukan RefreshDatabase dalam transaksi);
  - test menjalankan **maksimal 4 proses PHP** paralel (Process pool), yang masing-masing menjalankan `tests/Concurrency/worker.php`; skrip itu mem-boot aplikasi lalu memanggil Action domain;
  - semua proses dimulai bersamaan memakai barrier (misalnya menunggu sampai timestamp yang sama);
  - setelah semua selesai, test memeriksa invariannya di DB.
- Skenario, dengan ID sebagai awalan nama test:
  - **C1.** 4 penerbitan dokumen paralel menghasilkan nomor yang unik dan berurutan.
  - **C2.** Dua SJ paralel untuk sisa qty PO yang sama: total yang terkirim ≤ qty PO, dan satu ditolak dengan pesan domain.
  - **C3.** Dua verify pembayaran paralel yang bersama-sama melebihi tagihan: hanya satu yang terverifikasi.
  - **C4.** Dua invoice paralel dari SJ yang sama: hanya satu yang berhasil.
  - **C5.** Revisi PO paralel dengan issue SJ: invarian qty dan status PO tetap konsisten.
- Kalau sebuah skenario menemukan race condition, **perbaiki kodenya** (urutan lock: PO → SJ → invoice → pembayaran) dan sebutkan di laporan.

**S2. Perintah preflight** `php artisan app:preflight` (domain Shared, folder Console). Perintah ini mengecek lingkungan, lalu mencetak OK/GAGAL per baris dan mengembalikan exit code ≠ 0 kalau ada yang gagal. Yang dicek:
- versi PHP ≥ 8.5;
- ekstensi yang dibutuhkan: pdo_mysql, mbstring, bcmath, gd, zip, xml, intl;
- `APP_KEY` terisi;
- di produksi: `APP_DEBUG=false` dan HTTPS di `APP_URL`;
- folder `storage` dan `bootstrap/cache` bisa ditulis;
- koneksi DB berhasil dan tidak ada migrasi yang tertunda;
- tarif pajak dan role sudah di-seed;
- `SUPER_ADMIN_PASSWORD` terisi di produksi.

Setiap cek harus diuji dengan test.

**S3. `docs/deploy-hostinger.md`.** Checklist langkah demi langkah:
- pilih PHP 8.5 di hPanel;
- upload kode atau git deploy, dengan document root ke `public`;
- `composer install --no-dev --optimize-autoloader`;
- isi `.env` produksi;
- `php artisan key:generate`, `migrate --force`, dan `db:seed --class=...` (sebutkan seeder mana yang aman di produksi; jangan MasterDataDemoSeeder);
- `storage:link`, lalu `config:cache`, `route:cache`, `view:cache`;
- build aset lokal (`npm run build`), lalu upload `public/build`;
- cron `* * * * * php /path/artisan schedule:run`;
- SSL/HTTPS di hPanel;
- backup harian di hPanel;
- jalankan `app:preflight`;
- uji login Super Admin, lalu ganti password;
- prosedur update versi berikutnya dan rollback.

## Selesai bila

- Kedua branch lulus full suite dan `--group=concurrency` di MySQL.
- QA (Yono) PASS untuk matriks H1/H2, C1–C5, dan preflight.
- QA melakukan E2E lengkap sekali di DB sementara: QT → PO → SJ → Invoice → Pembayaran → Closed → void berantai.

## Info Hostinger (dari user, 2026-12-09)

- PHP 8.5, database **MySQL**, dan akses **SSH** tersedia.
- Karena ada SSH, deploy memakai `git pull` dan `composer` lewat SSH. Upload manual hanya sebagai cadangan.
- Versi MySQL persisnya belum diketahui. Kemungkinan 8.0.x, sedangkan lokal memakai 9.7. Karena itu `app:preflight` harus menampilkan versi server DB dan **gagal kalau di bawah 8.0**. Fitur SQL yang dipakai juga tidak boleh di luar MySQL 8.0.
- Cron diatur lewat menu Cron Jobs di hPanel. Path PHP dicek lewat SSH dengan `which php`.

## Koreksi setelah QA (Yono: PASS, 4 minor)

1. **Hak role bawaan setelah go-live (keputusan Narto).** `db:seed` (`DatabaseSeeder`) hanya dijalankan **sekali saat instalasi pertama**. Setelah produksi berjalan, setiap perubahan permission atau hak bawaan role (misalnya permission baru, atau role mendapat hak baru) dikirim sebagai **migration data** yang hanya menambah hak itu, sehingga ikut jalan lewat `migrate --force`. `RoleSeeder` tidak pernah dijalankan ulang di produksi karena `syncPermissions` akan menimpa perubahan admin. Produksi belum pernah di-deploy, jadi hak Fase 10 (`report.print` finance) cukup lewat seeder instalasi pertama. Aturan ini juga dicatat di `docs/team.md` dan di panduan deploy.
2. **Panduan deploy:**
   - jangan menghapus `SUPER_ADMIN_PASSWORD`; ganti nilainya dengan string acak panjang setelah password Super Admin diubah lewat UI;
   - tambahkan `php -v` di SSH sebelum `composer install`, dengan cara memilih binary PHP 8.5 kalau CLI-nya berbeda;
   - jelaskan cara `git clone` repo privat (deploy key, read-only).
3. **Test audit revisi PO** diperkuat (Q1 LEMAH).
4. **Nit yang ikut diperbaiki:** cabang ternary mati di C5, dan barrier konkurensi diganti dari berbasis waktu menjadi berbasis kesiapan, yaitu menunggu semua worker siap sebelum mulai.
5. **Nit yang diterima, tidak diubah:** causer pada entri audit berantai (PO closed/reopened, dan sejenisnya) diambil dari sesi login. Semua aksi pengguna lewat HTTP, jadi causer selalu terisi. Dari CLI/tinker causer kosong, dan ini dicatat di matriks audit.
