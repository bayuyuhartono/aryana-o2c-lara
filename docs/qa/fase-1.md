# Brief QA — Fase 1 Access (RBAC)

Untuk: Wardoyo (QA). Dari: Narto (PM sekaligus lead architect).

## Acuan

- `docs/qa/fase-1-kontrak.md` (mengikat, termasuk semua bagian tambahannya);
- PRD §2 dan §6;
- keputusan #7, #9, dan #10 di `docs/prd-review.md`;
- `docs/plan.md` Fase 1;
- skill di `.claude/skills/`.

**Jangan mengubah kode.**

## Cakupan

Hanya Fase 1: `app/Domains/Access`, `app/Models/User.php`, migration dan seeder Access, view `access/`, sidebar, middleware, dan pagination.

**Abaikan** file di `app/Domains/{Customer,Material,Product}` beserta migration dan test-nya. Itu Fase 2 yang sedang dikerjakan paralel dan akan di-QA terpisah. Kalau test Fase 2 gagal, cukup catat sebagai info, bukan temuan Fase 1.

## Yang dijalankan

```
php artisan migrate:fresh --seed   # pakai DB SQLite sementara seperti Fase 0
php artisan db:seed                # jalankan ulang untuk mengecek idempotent
php artisan test --compact
vendor/bin/pint --test
npm run build
php artisan route:list --except-vendor
```

## Checklist

### Hak default dan resolusi
- [ ] Ada 79 permission (13 modul × 6 aksi, ditambah `material.sync_master`).
- [ ] Hak default kelima role sesuai tabel di kontrak.
- [ ] Urutan resolusi: nonaktif → Super Admin → tolak → izinkan → role.
- [ ] `Gate::before` hanya memutuskan ability permission. Ability policy tetap jatuh ke policy.

### Override per user
- [ ] Tiga pilihan (ikut role/izinkan/tolak) tersimpan dengan benar.
- [ ] Hak efektif dan sumbernya tampil di halaman override.
- [ ] Override langsung berefek ke akses halaman.

### User
- [ ] CRUD berjalan dan tidak ada hard delete.
- [ ] Email unik.
- [ ] Password opsional saat edit.
- [ ] `is_active` tidak bisa diubah lewat mass assignment.

### User nonaktif
- [ ] Ditolak saat login dengan pesan jelas, tetapi status akun tidak bocor kalau password salah.
- [ ] Sesi yang sedang berjalan diputus.

### Penjaga
- [ ] Super Admin aktif terakhir tidak bisa dinonaktifkan atau diturunkan rolenya.
- [ ] User tidak bisa menonaktifkan dirinya sendiri.

### Anti-eskalasi (bagian kontrak "Pencegahan eskalasi hak" dan "tidak bisa memberi hak yang tidak dimiliki")
- [ ] Coba setiap jalur lewat request yang dimanipulasi, bukan hanya lewat UI.
- [ ] Non-Super-Admin tidak bisa menyentuh akun Super Admin.
- [ ] Non-Super-Admin tidak bisa mengubah role atau override dirinya sendiri.
- [ ] Non-Super-Admin tidak bisa mengedit matrix role yang ia pegang.
- [ ] Non-Super-Admin tidak bisa memberi permission, override izinkan, atau role di luar haknya sendiri.

### Otorisasi
- [ ] Setiap route tulis dan baca dilindungi.
- [ ] Akses ilegal menghasilkan 403.
- [ ] Menu dan tombol mengikuti permission.

### Audit log
- [ ] Perubahan permission role tercatat dengan old/new.
- [ ] Perubahan override tercatat dengan old/new.
- [ ] Perubahan role user tercatat dengan old/new.
- [ ] Perubahan aktif/nonaktif tercatat dengan old/new.
- [ ] Tidak ada log kalau nilainya tidak berubah.

### Seeder
- [ ] Idempotent.
- [ ] Rerun tidak menimpa hak yang sudah diubah lewat UI.
- [ ] Super Admin mendapat role `super-admin`.

### UI
- [ ] Memakai daisyUI 5 dan komponen bersama.
- [ ] Matrix read-only untuk `role.read` saja dan untuk role `super-admin`.

### Standar bahasa (lihat `docs/team.md`)
- [ ] Di `app/`, `database/`, `tests/`, `routes/`, `config/`, dan `resources/views/` tidak ada identifier, nama test, atau pesan exception berbahasa Indonesia. Ini berlaku juga untuk file Fase 0. **Bahasa komentar dan PHPDoc TIDAK diperiksa**; itu dikerjakan agent lain.
- [ ] Teks UI memakai `__()` dan tampil berbahasa Indonesia dengan `APP_LOCALE=id`.
- [ ] Ada `lang/id/{validation,auth,pagination,passwords}.php`.
- [ ] File terjemahan domain berada di `app/Domains/*/lang/id.json` dan dimuat oleh provider domain masing-masing.

### Struktur dan test
- [ ] Struktur sesuai skill `domain-modular`.
- [ ] Setiap aturan di atas punya test perilaku.

## Catatan keputusan PM (jangan dilaporkan sebagai bug)

- Semua keputusan di brief Fase 0 tetap berlaku, termasuk bahwa warna tema tidak perlu test otomatis.
- Dashboard cukup memakai middleware `auth` sampai Fase 9.
- `user.delete` belum dipakai karena tidak ada hard delete user.
- Struktur override disimpan bersarang (`overrides[modul][aksi]`) karena nama permission mengandung titik.
- `TaxRateSeeder` diubah dari Fase 0 (perbaikan idempotensi). Ini disengaja.

## Laporan

Tulis ke `docs/qa/fase-1-hasil.md` dengan format yang sama seperti Fase 0: Verdict, tabel temuan, dan output perintah.
