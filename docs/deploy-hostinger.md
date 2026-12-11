# Deploy ke Hostinger

Panduan langkah demi langkah untuk memasang ACM O2C di Hostinger, lalu memperbarui dan memutar balik versinya.

**Yang diketahui dari paket Hostinger:** PHP 8.5, database MySQL, dan akses SSH tersedia. Versi MySQL persisnya belum diketahui (kemungkinan 8.0.x; lokal memakai 9.7). Aplikasi membutuhkan **MySQL ≥ 8.0** (atau MariaDB ≥ 10.3); `app:preflight` menampilkan versi server dan gagal kalau di bawah itu.

**Cara deploy utama: SSH** (`git clone`/`git pull` dan `composer` langsung di server). Upload manual lewat File Manager/SFTP hanya cadangan kalau SSH tidak bisa dipakai (lihat bagian "Cadangan: upload manual").

Ganti nilai di dalam `< >` dengan nilai asli. Semua perintah dijalankan di folder proyek di server, kecuali disebut lain.

---

## A. Persiapan satu kali di hPanel

1. **Pilih PHP 8.5.** hPanel → Websites → *domain* → Advanced → PHP Configuration → pilih PHP 8.5. Aktifkan ekstensi `pdo_mysql`, `mbstring`, `bcmath`, `gd`, `zip`, `xml`, `intl` (kebanyakan sudah aktif). Naikkan `memory_limit` ke 256M kalau ada.
2. **Buat database MySQL.** hPanel → Databases → Management → buat database, user, dan password. Catat nama database, user, password, dan host (biasanya `localhost`).
3. **Aktifkan SSH.** hPanel → Advanced → SSH Access. Catat host, port, dan user. Masuk dengan `ssh -p <port> <user>@<host>`.
4. **Arahkan document root ke folder `public`.** hPanel → Websites → *domain* → Advanced → *document root* (atau Domains → Edit): arahkan ke `<folder proyek>/public`. Folder proyek tidak boleh bisa diakses langsung dari web (`.env` dan `storage` ada di dalamnya).
5. **Aktifkan SSL.** hPanel → Security → SSL → pasang SSL gratis untuk domain, lalu nyalakan **Force HTTPS**. Aplikasi juga memaksa HTTPS di produksi.
6. **Aktifkan backup harian.** hPanel → Files → Backups. Pastikan backup otomatis harian menyala (lihat juga bagian "Backup" di bawah).

## B. Deploy pertama

1. **Ambil kode** (SSH, di luar folder proyek). Untuk repository privat, pakai **deploy key read-only** supaya server hanya bisa membaca repository:
   ```bash
   ssh-keygen -t ed25519 -C "deploy-hostinger" -f ~/.ssh/acm_deploy -N ""
   cat ~/.ssh/acm_deploy.pub      # salin hasilnya
   ```
   Di GitHub: repository → Settings → Deploy keys → Add deploy key, tempel kunci publik tadi, **jangan centang "Allow write access"**. Lalu daftarkan kunci itu di server (`~/.ssh/config`):
   ```
   Host github-acm
       HostName github.com
       User git
       IdentityFile ~/.ssh/acm_deploy
       IdentitiesOnly yes
   ```
   Uji dengan `ssh -T git@github-acm` (harus menyapa repository), lalu:
   ```bash
   git clone git@github-acm:<organisasi>/<repository>.git <folder-proyek>
   cd <folder-proyek>
   git checkout <tag-atau-branch-rilis>
   ```
   (Kalau repository ada di GitLab/Bitbucket, langkahnya sama: tambahkan kunci publik sebagai *deploy key* read-only di sana.)
2. **Pastikan binary PHP-nya 8.5 sebelum `composer install`.** CLI lewat SSH bisa berbeda dari versi yang dipilih di hPanel:
   ```bash
   php -v
   ```
   Kalau yang tampil bukan 8.5.x, cari binary 8.5 dan pakai itu untuk semua perintah `php` dan `composer` di panduan ini:
   ```bash
   ls /opt/alt/ | grep php            # biasanya ada php85
   /opt/alt/php85/usr/bin/php -v      # lokasi umum; sesuaikan dengan hasil ls
   alias php=/opt/alt/php85/usr/bin/php     # berlaku untuk sesi SSH ini saja
   ```
   Untuk composer di sesi yang sama: `php $(which composer) install ...` atau `php composer.phar install ...`. Cron memakai path PHP yang sama (langkah B.11), jadi isi path lengkapnya di cron.
   Lalu pasang dependensi PHP tanpa paket dev:
   ```bash
   composer install --no-dev --optimize-autoloader
   ```
   Kalau `composer` tidak ada di server, pakai `php composer.phar` (unduh dari getcomposer.org).
3. **Siapkan `.env` produksi.**
   ```bash
   cp .env.example .env
   ```
   Isi minimal (blok produksi ada di `.env.example`, dalam bentuk komentar):
   ```dotenv
   APP_ENV=production
   APP_DEBUG=false
   APP_URL=https://<domain-anda>
   SESSION_SECURE_COOKIE=true
   QUEUE_CONNECTION=sync

   DB_CONNECTION=mysql
   DB_HOST=<host-database>
   DB_PORT=3306
   DB_DATABASE=<nama-database>
   DB_USERNAME=<user-database>
   DB_PASSWORD=<password-database>

   SUPER_ADMIN_NAME="Super Admin"
   SUPER_ADMIN_EMAIL=<email-super-admin>
   SUPER_ADMIN_PASSWORD=<password-awal-yang-kuat>

   COMPANY_NAME="PT Aryana Catur Mandiri"
   COMPANY_ADDRESS="Jl. Taman Ubud Cendana VII No. 16, Lippo Karawaci, Kabupaten Tangerang, Banten"
   COMPANY_PHONE="<telepon-klien>"
   COMPANY_EMAIL="<email-klien>"
   COMPANY_NPWP="<npwp-klien>"
   COMPANY_BANK_ACCOUNTS="<bank rekening a.n. nama>|<bank rekening a.n. nama>"
   COMPANY_LOGO_PATH=resources/images/company-logo.png
   ```
   **Data perusahaan dan logo wajib diganti dengan data klien sebelum go-live.** Nilai bawaan di `.env.example` dan file `resources/images/company-logo.png` hanyalah data DUMMY (telepon, email, NPWP, rekening bank, dan logo "ACM"; nama PT Aryana Catur Mandiri dan alamatnya sudah asli); kalau lupa diganti, kop surat SJ, invoice, dan kwitansi memuat data fiktif. Ganti file logo dengan logo klien (PNG, sekitar 300×120 px), atau arahkan `COMPANY_LOGO_PATH` ke file lain: path relatif dihitung dari folder proyek, path absolut juga boleh. Logo hanya dipakai pada cetak A4 (PDF), tidak pada dot matrix. Favicon (`public/favicon.svg`, `public/favicon.ico`, `public/apple-touch-icon.png`) juga masih memakai simbol dari logo dummy; ganti sekalian kalau klien punya ikon sendiri. Jalankan `php artisan config:cache` lagi setelah mengubah `.env`.
   `APP_DEBUG` harus `false` dan `APP_URL` harus `https://...`; `SUPER_ADMIN_PASSWORD` wajib diisi di produksi, kalau kosong seeder Super Admin berhenti. Jangan commit `.env`.
4. **Buat kunci aplikasi** (sekali; jangan diulang setelah ada data, karena mengganti kunci memutus sesi dan data terenkripsi):
   ```bash
   php artisan key:generate --force
   ```
5. **Migrasi database:**
   ```bash
   php artisan migrate --force
   ```
6. **Isi data awal** (aman di produksi):
   ```bash
   php artisan db:seed --force
   ```
   Ini menjalankan `DatabaseSeeder`: `PermissionSeeder`, `RoleSeeder`, `TaxRateSeeder` (PPN 11%, PPh 23 2%), dan `SuperAdminSeeder`. Semuanya idempotent (aman diulang). **Jangan menjalankan `MasterDataDemoSeeder`** di produksi: itu data contoh untuk lokal/QA, bukan data klien. Master data asli (klien, material, produk) dimasukkan lewat aplikasi.
7. **Tautan storage:**
   ```bash
   php artisan storage:link
   ```
8. **Aset frontend.** Folder `public/build` tidak ada di git, jadi harus dibangun lalu dikirim. Di komputer lokal:
   ```bash
   npm ci
   npm run build
   ```
   Lalu kirim isinya ke server (ganti port, user, host, dan folder):
   ```bash
   rsync -avz --delete -e "ssh -p <port>" public/build/ <user>@<host>:<folder-proyek>/public/build/
   ```
   (`scp -P <port> -r public/build <user>@<host>:<folder-proyek>/public/` juga bisa.) Kalau Node.js tersedia di server, boleh membangun di sana.
9. **Cache konfigurasi untuk produksi:**
   ```bash
   php artisan config:cache
   php artisan route:cache
   php artisan view:cache
   ```
10. **Izin folder.** `storage` dan `bootstrap/cache` harus bisa ditulis oleh user web:
    ```bash
    chmod -R ug+rwX storage bootstrap/cache
    ```
11. **Cron untuk jadwal Laravel** (misalnya kedaluwarsa otomatis quotation setiap hari 00:05). Cek path PHP dulu lewat SSH:
    ```bash
    which php
    ```
    hPanel → Advanced → Cron Jobs → tambah cron, jenis *Custom*, setiap menit (`* * * * *`):
    ```
    * * * * * <hasil-which-php> <path-absolut-folder-proyek>/artisan schedule:run >> /dev/null 2>&1
    ```
12. **Jalankan preflight** (lihat bagian "Membaca hasil preflight"):
    ```bash
    php artisan app:preflight
    ```
    Semua baris harus `OK` dan perintah berakhir dengan "All checks passed." (exit code 0). Perbaiki setiap baris `GAGAL` lalu ulangi.
13. **Uji login Super Admin.** Buka `https://<domain-anda>`, masuk dengan `SUPER_ADMIN_EMAIL` dan `SUPER_ADMIN_PASSWORD`, lalu **ganti password segera**: aplikasi belum punya layar ganti password sendiri, jadi ubah lewat menu manajemen pengguna (edit akun Super Admin, isi password baru). Setelah itu **jangan dikosongkan**: preflight produksi gagal kalau `SUPER_ADMIN_PASSWORD` kosong. Ganti nilainya di `.env` dengan string acak yang panjang (misalnya `openssl rand -base64 32`) yang tidak dipakai di mana pun, lalu `php artisan config:cache` lagi. Password sebenarnya sekarang hanya ada di akun Super Admin lewat UI.
14. **Uji cepat:** buka halaman dashboard dan daftar klien, buat satu quotation uji lalu cetak PDF-nya, kemudian hapus data uji.

## Membaca hasil preflight

`app:preflight` mencetak satu baris per cek: `OK` atau `GAGAL`, dan exit code bukan 0 kalau ada yang gagal.

| Cek | Kalau GAGAL |
|---|---|
| PHP ≥ 8.5 | Ganti versi PHP di hPanel (langkah A.1). |
| Ekstensi `pdo_mysql`, `mbstring`, `bcmath`, `gd`, `zip`, `xml`, `intl` | Aktifkan ekstensi di hPanel → PHP Configuration. |
| `APP_KEY` terisi | `php artisan key:generate --force`, lalu `config:cache`. |
| `APP_DEBUG` false dan `APP_URL` https (produksi) | Perbaiki `.env`, lalu `config:cache`. |
| `storage` dan `bootstrap/cache` bisa ditulis | `chmod -R ug+rwX storage bootstrap/cache`. |
| Koneksi database | Periksa `DB_*` di `.env`; host biasanya `localhost`. |
| Versi server DB (MySQL ≥ 8.0, MariaDB ≥ 10.3) | Hubungi Hostinger atau pilih paket/versi database yang lebih baru. Versi server ikut dicetak di baris itu. |
| Tidak ada migrasi tertunda | `php artisan migrate --force`. |
| Tarif pajak dan role sudah di-seed | Hanya pada instalasi pertama: `php artisan db:seed --force`. Pada produksi yang sudah berjalan, **jangan** menjalankan `db:seed` (menimpa hak akses); periksa apakah migrasi data terakhir sudah jalan (`php artisan migrate --force`) atau hubungi pengembang. |
| `SUPER_ADMIN_PASSWORD` terisi (produksi) | Isi dengan string acak yang panjang di `.env`, lalu `php artisan config:cache`. Tidak perlu `db:seed`. |
| Kop surat bukan data dummy (produksi) | Isi `COMPANY_PHONE`, `COMPANY_EMAIL`, `COMPANY_NPWP`, `COMPANY_BANK_ACCOUNTS` dengan data klien di `.env` (nama dan alamat sudah asli), dan ganti file logo (atau arahkan `COMPANY_LOGO_PATH` ke logo klien; logo dibandingkan isinya, jadi salinan logo dummy yang diganti nama tetap terdeteksi). Lalu `php artisan config:cache`. Di luar produksi cek ini hanya memberi catatan "dummy data" dan tidak gagal. |

---

## Memperbarui ke versi berikutnya

Lakukan di luar jam kerja, dan **backup database dulu** (hPanel → Backups → buat backup baru, atau `mysqldump -u <user> -p <database> > backup-$(date +%F).sql`).

```bash
cd <folder-proyek>
php artisan down                      # halaman pemeliharaan
git fetch --tags
git rev-parse --short HEAD            # catat versi sekarang, untuk rollback
git checkout <tag-atau-commit-baru>
composer install --no-dev --optimize-autoloader
php artisan migrate --force           # TANPA db:seed, lihat catatan di bawah
php artisan config:cache && php artisan route:cache && php artisan view:cache
php artisan app:preflight
php artisan up
```

**Jangan menjalankan `db:seed` saat update.** `db:seed` hanya dijalankan **sekali, saat instalasi pertama**. `RoleSeeder` memakai `syncPermissions`, jadi menjalankannya lagi menimpa perubahan hak akses yang dibuat admin lewat UI. Kalau sebuah rilis butuh permission baru atau hak bawaan baru untuk sebuah role, hak itu dikirim sebagai **migration data** yang hanya menambah hak tersebut dan ikut jalan lewat `migrate --force` (aturan di `docs/team.md`, bagian "Hak akses setelah go-live").

Kalau frontend berubah: bangun `npm run build` secara lokal lalu `rsync` ulang `public/build/` (langkah B.8) **sebelum** `php artisan up`.

Setelah `up`, uji login dan satu alur singkat (buka dokumen, cetak PDF).

## Rollback

1. `php artisan down`.
2. Kembalikan kode ke versi sebelumnya (hash yang dicatat saat update): `git checkout <hash-lama>`, lalu `composer install --no-dev --optimize-autoloader`.
3. **Database:** kalau rilis yang gagal punya migrasi, jangan menjalankan `migrate:rollback` secara asal. Pulihkan dari backup yang dibuat sebelum update (impor `backup-....sql`, atau Restore dari hPanel → Backups). Kalau rilis tidak punya migrasi, database tidak perlu disentuh.
4. Bangun ulang cache (`config:cache`, `route:cache`, `view:cache`), kirim ulang `public/build/` versi lama kalau frontend ikut berubah, jalankan `php artisan app:preflight`, lalu `php artisan up`.
5. Catat penyebab kegagalan sebelum mencoba rilis lagi.

## Backup

- Aktifkan **backup harian** di hPanel (langkah A.6). Cek sebulan sekali bahwa backup terbaru benar-benar ada.
- Sebelum setiap update dan sebelum menjalankan migrasi: buat backup manual (lihat bagian update).
- Backup mencakup database **dan** folder `storage/app` (file yang diunggah).
- Simpan satu salinan di luar Hostinger (unduh `.sql`) secara berkala.

## Cadangan: upload manual (tanpa SSH)

Hanya dipakai kalau SSH tidak bisa dipakai.

1. Di komputer lokal: `composer install --no-dev --optimize-autoloader` dan `npm ci && npm run build`.
2. Kompres seluruh proyek **termasuk** `vendor/` dan `public/build/`, tanpa `.env`, `.git`, dan `node_modules`; unggah lewat File Manager lalu ekstrak.
3. Buat `.env` di server (langkah B.3). Perintah artisan tanpa SSH bisa dijalankan lewat hPanel → Advanced → Cron Jobs (jadwalkan sekali, lalu hapus) atau terminal web kalau tersedia: `key:generate --force`, `migrate --force`, `db:seed --force` (instalasi pertama saja), `storage:link`, `config:cache`, `route:cache`, `view:cache`, `app:preflight`.
4. Lanjutkan dari langkah B.10 sampai B.14.

## Catatan teknis

- `QUEUE_CONNECTION=sync`: aplikasi tidak memakai antrean di produksi, jadi tidak perlu worker.
- Aplikasi hanya memerlukan satu cron (`schedule:run` setiap menit).
- `composer.json` mengizinkan PHP ^8.3, tetapi `app:preflight` menuntut **PHP ≥ 8.5** untuk produksi.
- Setelah mengubah `.env`, selalu jalankan `php artisan config:cache` (config yang di-cache tidak membaca `.env` lagi).
