Verdict: PASS

# QA UI — Modernisasi Sidebar dan Login

Yono, branch `ui-modern-shell`, HEAD `93cb084`. **0 blocker / 0 major / 2 minor** (+2 nit). Verifikasi lewat kode dan test, tanpa browser.

`DB_DATABASE=acm_o2c_test_yono php artisan test tests/Feature/Shared/ModernShellTest.php tests/Feature/Access --compact` → 179 test lulus, 1139 assertion. Full suite tidak dijalankan.

| Pemeriksaan | Hasil |
|---|---|
| (1) Perilaku login | PASS. `git diff main...HEAD` tidak menyentuh `app/Domains/Access`, `routes`, atau `app/Http`: route, throttle, remember, dan redirect tidak berubah. Perubahan hanya di view: `login.blade.php` tetap POST ke `login.store`, field `email`, `password`, `remember` (nilai 1), `@csrf`, dan `old('email')`. Error `email` (termasuk pesan throttle) tampil di alert; error `password` tetap tampil. Test Access lulus semua. |
| (2) Badge Pending | PASS. `PendingPaymentsComposer` menghitung `Payment` berstatus Pending dengan satu query `count()`, hanya kalau `can('payment.approve')`, selain itu `null`. Sidebar menampilkan badge hanya kalau angka > 0. Test: finance melihat `3` (3 pending, verified dan rejected tidak dihitung), sales tidak ada badge, badge hilang kalau 0 dan setelah hak `payment.approve` dicabut lewat override. |
| (3) `company.logo` | PASS. Path hanya dari `CompanyProfile` (config), tidak ada input request, jadi tidak ada path traversal. Hanya ekstensi png/jpg/jpeg/gif/webp yang disajikan, selain itu atau tanpa logo → 404 (SVG tidak diizinkan). Test mencakup png dan tanpa logo. |
| (4) Aksesibilitas dan submit | PASS. Toggle password: `<button type="button">` dengan `aria-label`, `aria-pressed`, ikon `aria-hidden`, area sentuh 44px di mobile. Submit lock: tombol dinonaktifkan saat `submit`; validasi gagal dari server memuat halaman baru (tombol aktif lagi), validasi browser yang menolak tidak memicu `submit`, dan `pageshow` membuka kunci setelah back/bfcache. Tidak ada test JS (tidak ada tooling), hanya markup. |
| (5) `.filter-bar` | PASS. Diff di 6 index dan `master-filter` hanya menambah class `filter-bar` dan mengubah tombol jadi `btn-primary`; `name`, `action`, dan input hidden tidak berubah. CSS hanya mengatur layout grid di mobile. Test memeriksa kedelapan halaman index. |

## Temuan

1. **Minor (test).** Route logo tidak diuji untuk ekstensi non-raster (misalnya `.svg` atau `.php` di `COMPANY_LOGO_PATH` → 404). Kodenya benar, tetapi allowlist tidak terkunci test.
2. **Minor (test).** Klaim "satu query" untuk badge tidak diuji, dan test "failed or throttled login" hanya menguji login gagal, bukan throttle (perilaku throttle tidak berubah dan dicakup test Access).

Nit: (a) toggle password mengganti `aria-label` sekaligus `aria-pressed`, sehingga pembaca layar bisa membaca keadaan dua kali ("Sembunyikan password, ditekan"); cukup pakai salah satu. (b) Logo disajikan dengan `Cache-Control: public, max-age=86400`, jadi logo baru bisa tertunda sampai sehari di browser pengguna.

# Re-QA UI (sempit)

Yono, branch `ui-modern-shell`, HEAD `875bea9` (hanya `ModernShellTest.php` yang berubah). **0 blocker / 0 major / 0 minor.** Kedua minor tertutup.

`DB_DATABASE=acm_o2c_test_yono php artisan test --compact tests/Feature/Shared/ModernShellTest.php` → 32 test lulus, 102 assertion.

| Pemeriksaan | Hasil |
|---|---|
| (1) Logo non-raster | PASS. Test menulis file berisi `<?php echo "SECRET-CONTENT";` dengan ekstensi svg, php, txt, html, dan pdf, lalu mengarahkan `company.logo_path` ke sana: respons 404 dan isinya tidak tersaji. Test pasangan memastikan png, jpg, jpeg, gif, webp, dan `PNG` (huruf besar) tetap 200. File sementara dihapus di `finally`. |
| (2) Badge satu query | PASS. Test menyalakan query log, membuka halaman, dan menghitung query ke `from \`payments\``: finance tepat 1, sales 0. Kode composer memang satu `count()` yang hanya jalan untuk `payment.approve`. |

Catatan: test hanya mengunci ekstensi, bukan isi file, sesuai perilaku kode (allowlist ekstensi dari path config, tanpa input request).
