Verdict: FAIL

# Hasil QA Fase 2 — Master Data

Tanggal: 2026-12-09. Pemeriksa: Wardoyo (t11), penugasan Narto (t12).

**Temuan: 0 blocker / 0 major / 1 minor.** Tidak ditemukan kegagalan fungsional pada test dan interaksi browser yang berhasil diperiksa. Aturan penempatan terjemahan umum belum sepenuhnya dipenuhi. Pagination browser masih **tidak diverifikasi**, dengan batas pemeriksaan dijelaskan di bawah.

Acuan: `docs/qa/fase-2.md`, seluruh `docs/qa/fase-2-kontrak.md`, PRD §5.1, keputusan #7/#11, hak default kontrak Fase 1, aturan bahasa `docs/team.md`, serta skill domain-modular, laravel-best-practices, testing-best-practices dan daisyui-blade. HEAD saat audit `a4c732c`; implementasi Fase 2 berada di working tree. Bahasa komentar/PHPDoc tidak dinilai.

## Tabel temuan

| # | Severity (blocker/major/minor) | File:line | Temuan | Cara reproduksi |
|---|---|---|---|---|
| 1 | minor | `app/Domains/Product/lang/id.json:31`; `app/Domains/Material/lang/id.json:18` | Key umum `Unit` didefinisikan di dua JSON domain, belum dipusatkan di `lang/id.json`. Ini melanggar checklist Bahasa dan aturan team.md bahwa JSON Laravel memakai namespace global, kata umum hanya di root, dan key yang sama tidak didefinisikan di dua file. Kedua nilai saat ini sama-sama `Satuan`, sehingga belum ada perbedaan teks UI; risikonya konflik pemeliharaan/urutan load. | Jalankan `rg -n '"Unit"' lang/id.json app/Domains/*/lang/id.json`. Hasil dua definisi domain, tanpa definisi root. Pemeriksaan irisan seluruh key JSON juga menghasilkan satu duplikasi: Unit pada Product dan Material. Usulan: pindahkan satu definisi Unit ke root dan hapus kedua definisi domain, lalu verifikasi terjemahan UI tetap Satuan. |

## Perintah dan output ringkas

SQLite sementara: `/private/tmp/aryana-qa-fase-2.sqlite`. Database aplikasi tidak dipakai. File kosong disiapkan terlebih dahulu. Suite memakai SQLite `:memory:`.

| Perintah | Exit code | Output ringkas |
|---|---|---|
| `DB_CONNECTION=sqlite DB_DATABASE=/private/tmp/aryana-qa-fase-2.sqlite DB_URL= php artisan migrate:fresh --seed --no-interaction` | 0 | 15 migration DONE; PermissionSeeder, RoleSeeder, TaxRateSeeder, SuperAdminSeeder DONE. |
| `DB_CONNECTION=sqlite DB_DATABASE=/private/tmp/aryana-qa-fase-2.sqlite DB_URL= php artisan db:seed --class=MasterDataDemoSeeder --no-interaction` | 0 | MasterDataDemoSeeder DONE, 51 ms. Data awal sesuai kontrak: 3 klien, 10 material, 2 produk dengan BOM; idempotensi/count juga diuji ProductActionsTest. |
| `php artisan test --compact` | 0 | `{"tool":"pest","result":"passed","tests":373,"passed":373,"assertions":1763,"duration_ms":37070}` |
| `vendor/bin/pint --test` | 0 | `{"tool":"pint","result":"passed"}` |
| `npm run build` | 0 | Vite 8.4.2; daisyUI 5.8.3; 3 modules transformed; built in 346ms; CSS 140.33 kB / gzip 22.62 kB. Pemberitahuan optional fontaine untuk optimized font fallbacks tidak menggagalkan build. |
| `php artisan route:list --except-vendor` | 0 | 45 route global. Customer/Product masing-masing index/create/store/show/edit/update/destroy/activate/deactivate. Material memiliki jalur tersebut ditambah PUT materials/{material}/price. |
| `DB_CONNECTION=sqlite DB_DATABASE=/private/tmp/aryana-qa-fase-2.sqlite DB_URL= APP_URL=http://127.0.0.1:8122 php artisan serve --host=127.0.0.1 --port=8122 --no-interaction` | Berjalan | Percobaan sandbox ditolak saat listen (`Operation not permitted`); setelah izin eskalasi server berjalan pada loopback port 8122. Browser mengakses server ini dan CSS hasil build. |

Versi dikonfirmasi dengan `composer show --direct` dan package.json: Laravel 13.45.0, permission 8.6.0, activitylog 5.1.7, Pest 5.4.0, plugin Laravel Pest 5.0.1; tidak mengubah dependensi.

## Browser wajib

Browser bawaan awalnya gagal dengan `The browser access host is unavailable`. QA beralih ke Chrome melalui kontrol native, membuka tab QA baru, lalu berhasil login memakai akun Super Admin lokal dari brief. Prompt penyimpanan password ditolak.

| Pemeriksaan | Hasil | Observasi |
|---|---|---|
| Login Super Admin dan menu Master Data | PASS | Dashboard menampilkan Super Admin serta tautan Klien, Material, Produk. |
| Editor BOM: tambah/hapus baris JavaScript | PASS | Pada produk baru, tombol tambah diklik dua kali: muncul dua baris material/takaran/catatan. Hapus baris pertama menyisakan satu baris. Screenshot menunjukkan form dan kontrol tersusun tanpa tumpang tindih. Tidak menyimpan produk percobaan. |
| Checkbox alamat tagih | PASS | Pada klien baru, ketik `QA Shipping Address`, centang checkbox: alamat tagih tersalin dan read-only. Ubah alamat kirim menjadi `QA Shipping Updated`: alamat tagih ikut berubah. Hilangkan centang: alamat tagih kembali editable. Tidak menyimpan klien percobaan. |
| Tabel dan pencarian/filter material | PASS untuk tabel dan pencarian | Daftar demo 10 material tampil dengan kode, nama, satuan, stok, harga, status dan aksi. Cari MAT-009 menghasilkan satu baris Hollow besi 40x40, Rp120.000; screenshot tabel/filter rapi. Interaksi filter status aktif/nonaktif di browser belum dicoba; perilakunya lulus test HTTP. |
| Pagination dan tampilannya | **tidak diverifikasi** | Data demo awal kurang dari 15 material sehingga pagination tidak muncul. QA menambahkan 6 material fixture lewat factory hanya pada DB sementara, menjadi 16, lalu mencoba reset filter/navigasi/reload. Kontrol native Chrome kemudian tidak lagi mengembalikan konten halaman dan screenshot kosong/abu-abu. Tidak ada klaim PASS visual pagination. |

Setelah gangguan browser, pemeriksaan HTTP server lokal dengan izin loopback mendapat 200 untuk login. Karena itu gangguan observasi Chrome tidak dilaporkan sebagai bug aplikasi. Tab QA ditutup; tab pengguna lain tidak diubah. Pencarian, status dan ukuran pagination 15 tetap tercakup test HTTP, tetapi itu tidak menggantikan verifikasi visual yang belum selesai.

## Checklist hasil

| Area/aturan | Hasil | Bukti |
|---|---|---|
| Tipe uang unsignedBigInteger; stok/takaran decimal(14,4) | PASS pada inspeksi | Migration materials/latest_price, history old/new, products/standard_price sesuai kontrak. Stock dan quantity decimal(14,4); cast/desimal dan hitungan produksi memakai string/BigDecimal/Rupiah. |
| Kode uppercase/unik dan is_active | PASS | Mutator uppercase + UniqueCode/Form Request; unique DB per tabel; active default/index dan scope. Test benturan beda case serta toggle lulus. |
| FK restrict/cascade dan index history | PASS | BOM→material restrict; BOM→product cascade; history→material cascade; index material_id/changed_at. Test penghapusan material terpakai ditolak, produk menghapus BOM, material tidak terpakai menghapus history. |
| Customer CRUD dan NPWP | PASS | CustomerActionsTest/CustomerPagesTest menguji digit-only 15/16, format 15 digit, validasi, create/read/update/delete, alamat sama, pencarian/status/toggle dan permission tombol. |
| Checkbox alamat dan dua kolom tersimpan | PASS | Test POST memeriksa kedua alamat; browser mengonfirmasi copy/live sync/read-only/editable. |
| Material initial price history | PASS | CreateMaterial mencatat Initial, old null, new price, user. Test action dan HTTP lulus. |
| Edit material tidak mengubah harga termasuk field manual | PASS | latest_price bukan fillable dan bukan rule edit; UpdateMaterial mengabaikannya. Test menyuntik harga 1 dan memastikan harga/history tidak berubah. |
| Ubah harga Manual, user dan no-op | PASS | HTTP price action mengirim actor dan sumber Manual; test new/old/user serta harga sama tidak menambah history. |
| Riwayat harga dan lock/stale instance | PASS | Riwayat ditampilkan newest changed_at lalu id, paginated 15. UpdateMaterialPrice membuka transaksi dan lockForUpdate pada row DB; test stale instance merekam old price DB, bukan instance lama. Race MySQL ditunda Fase 11 sesuai brief. |
| Material di BOM tidak boleh dihapus + flash | PASS | FK nyata SQLite + DeleteUnusedRecord/RecordInUse, test HTTP mempertahankan record dan memeriksa pesan flash Indonesia. |
| Product/BOM dinamis dan penyimpanan | PASS | Test create/update/replace/empty BOM; browser tambah/hapus baris bekerja. |
| Duplikat material/takaran >0 | PASS | SyncProductBom dan request menolak duplikasi, nol, negatif, >4 desimal, terlalu besar dan material tidak ditemukan; gagal sync mempertahankan BOM lama. |
| Material nonaktif baru vs baris lama | PASS | Penambahan baru ditolak; material yang sudah di BOM tetap boleh disimpan/diubah takarannya. Test action dan HTTP memeriksa aturan serta pilihan inactive hanya pada barisnya sendiri, tidak di template baris baru. |
| Peringatan inactive dan BOM kosong | PASS | Test halaman show/edit memeriksa warning inactive dan show memeriksa BOM kosong. Perhitungan warning saat load mengikuti keputusan PM. |
| Estimasi HPP | PASS | Controller membulatkan tiap baris dengan Rupiah lalu menjumlah. Test 0,5×15.001→7.501 dan 4×40.000→160.000, total 167.501. |
| Hapus produk menghapus BOM | PASS | Test aksi cascade dan HTTP delete lulus; material tetap ada. |
| Otorisasi PPIC | PASS | Dataset HTTP product/material mengizinkan CRUD penuh; policy/route/request sesuai permission modul. |
| Otorisasi sales | PASS | Customer create/read/update dan product read; material 403. Tidak dilaporkan sebagai bug karena sesuai keputusan PM. |
| Finance/management read-only dan user tanpa hak | PASS | Test HTTP menolak create/update/delete/toggle/price sesuai permission; menu dan tombol mengikuti can/policy. |
| Audit master dan BOM old/new | PASS | Trait audit ketiga master; test customer/material dan BOM memeriksa perubahan. SyncProductBom mencatat old/new lengkap beserta actor, no-op tanpa log tambahan. |
| Bahasa identifier/test/exception dan UI Indonesia | PASS pada pemeriksaan source | Source/test names/pesan sumber memakai Inggris dan __(); tampilan browser memakai Indonesia. Komentar tidak dinilai. Data demo Indonesia dan value enum satuan resmi bukan nama identifier. |
| Terjemahan umum hanya di root, tanpa key duplikat | FAIL | Duplikasi Unit pada dua domain: temuan #1. Irisan seluruh JSON diperiksa; hanya key tersebut yang ditemukan ganda. |
| Struktur domain dan komponen bersama | PASS | Domain PHP/routes/provider/policy pada tempatnya; default migration/factory/test sesuai skill. Shared helper digunakan lintas domain; product hanya membaca Material. UI field/textarea/table/filter/badge/modal dipakai bersama. |
| Test perilaku | PASS untuk aturan bisnis yang diperiksa, dengan batas UI | 373 test global hijau; test malformed ikut menjaga request/render ulang. Browser JavaScript telah dicoba nyata. Kontrak penempatan key terjemahan tidak dilindungi suite sehingga temuan #1 lolos; pagination visual belum diverifikasi. |

Sesuai catatan PM, RecordInUse customer/product menggunakan mock karena belum ada tabel dokumen downstream. Ini tidak dilaporkan sebagai bug. MasterDataDemoSeeder tetap manual, tidak dipanggil DatabaseSeeder, dan test membuktikan aman dijalankan ulang.

## Perubahan QA dan batas pemeriksaan

QA hanya menambahkan `docs/qa/fase-2-hasil.md` di repo. Tidak mengubah kode/test/dependensi/konfigurasi, tidak menjalankan formatter penulis source dan tidak melakukan commit. Build memperbarui artefak frontend yang diabaikan Git. Tambahan 6 fixture material hanya berada di DB sementara untuk percobaan pagination, bukan data aplikasi.

`.ai/rules` tidak ditemukan. Tidak menguji race MySQL; server browser menggunakan SQLite sementara. Verifikasi visual terbatas pada halaman yang berhasil diobservasi; pagination dan interaksi dropdown status browser ditandai tidak diverifikasi, tanpa menganggap kegagalan alat sebagai temuan aplikasi.
