Verdict: FAIL

# Hasil QA Fase 3 — Quotation

Tanggal: 2026-12-09. Pemeriksa: Wardoyo (t11), penugasan Narto (t12).

**Temuan: 0 blocker / 1 major / 1 minor.** Seluruh 473 test dan perintah wajib lulus, tetapi percobaan tambahan menemukan pembulatan diskon saat duplikat dan validasi checkbox diskon yang belum benar. Browser termasuk pagination Quotation dan Material berhasil dicoba.

Acuan: `docs/qa/fase-3.md`, seluruh kontrak `docs/qa/fase-3-kontrak.md` termasuk keputusan timezone/Send, skill `.claude/skills/o2c-transaction-document/SKILL.md`, PRD §3.1/§3.2/§4 Tahap 1, keputusan #1/#3/#4/#8/#9, hak Fase 1, aturan bahasa tim dan skill domain-modular/Laravel/testing/daisyui-blade. HEAD `779ebcc`; Quotation diperiksa pada working tree. Bahasa komentar/PHPDoc tidak dinilai.

## Tabel temuan

| # | Severity (blocker/major/minor) | File:line | Temuan | Cara reproduksi |
|---|---|---|---|---|
| 1 | major | `app/Domains/Quotation/Actions/DuplicateQuotation.php:37` | Diskon nominal dipotong ke integer dengan `(int)` saat duplikat, sehingga melanggar pembulatan HalfUp. Input nominal `1.50` diterima form dan dihitung DocumentCalculator menjadi Rp2 pada sumber. Dengan harga master tetap sama, salinan menjadi diskon Rp1 dan tagihannya naik Rp1. Perubahan ini bukan akibat refresh harga master atau batas diskon. | Login sales, produk aktif dengan standard_price=100, buat quotation quantity=1, unit_price=100, apply_discount=1, discount_type=nominal, discount_value="1.50", tanpa pajak. POST duplicate. Aktual: original discount_value="1.50", discount_amount=2; copy discount_value="1.00", discount_amount=1. Harapan: nominal yang sama tetap dibulatkan HalfUp menjadi Rp2. Gunakan normalisasi Rupiah sebelum pembatasan diskon ke subtotal dan tambahkan regresi pecahan nominal. |
| 2 | minor | `app/Domains/Quotation/Http/Requests/StoreQuotationRequest.php:81` (rules baris 29–45) | `apply_discount` diproses sebelum validasi dan tidak memiliki rule boolean. Nilai array diterima sebagai false, discount_type/value dibuang, lalu draft disimpan tanpa diskon. Ini tidak memenuhi checklist input rusak yang meminta array ditolak dengan validasi/render ulang. Tidak memicu 500, tetapi request rusak diam-diam mengubah hasil transaksi. UpdateQuotationRequest mewarisi pola yang sama. | Dengan payload create valid, kirim Accept application/json dan apply_discount=["1"], discount_type="nominal", discount_value="10". Aktual HTTP 302 menuju draft baru, tanpa error; discount_amount=0. Harapan 422 untuk apply_discount dan tidak menyimpan perubahan. Validasi bentuk boolean checkbox sebelum normalisasi diskon dan tambahkan kasus malformed flag. |

## Perintah wajib dan output

Database pemeriksaan: SQLite sementara `/private/tmp/aryana-qa-fase-3.sqlite`; suite dan percobaan HTTP tambahan menggunakan `:memory:`. Tidak memakai database aplikasi.

| Perintah | Exit code | Output ringkas |
|---|---|---|
| `DB_CONNECTION=sqlite DB_DATABASE=/private/tmp/aryana-qa-fase-3.sqlite DB_URL= php artisan migrate:fresh --seed --no-interaction` | 0 | 17 migration DONE, termasuk quotations dan quotation_items; PermissionSeeder, RoleSeeder, TaxRateSeeder, SuperAdminSeeder DONE. |
| `DB_CONNECTION=sqlite DB_DATABASE=/private/tmp/aryana-qa-fase-3.sqlite DB_URL= php artisan db:seed --class=MasterDataDemoSeeder --no-interaction` | 0 | MasterDataDemoSeeder DONE, 50 ms. |
| `php artisan test --compact` | 0 | `{"tool":"pest","result":"passed","tests":473,"passed":473,"assertions":2140,"duration_ms":45143}` |
| `vendor/bin/pint --test` | 0 | `{"tool":"pint","result":"passed"}` |
| `npm run build` | 0 | Vite 8.4.2; daisyUI 5.8.3; 3 modules transformed; built in 380ms; CSS 143.33 kB / gzip 23.12 kB. Pemberitahuan optional fontaine tidak menggagalkan build. |
| `php artisan route:list --except-vendor` | 0 | 57 route global; Quotation index/create/store/show/edit/update/destroy/send/approve/reject/void/duplicate terdaftar. |
| `php artisan schedule:list` | 0 | `5 0 * * * php artisan quotations:expire`, Next Due sekitar 13 jam pada waktu pengambilan output. Konfigurasi aplikasi Asia/Jakarta. |

Versi dikonfirmasi melalui composer show --direct: Laravel 13.45.0, permission 8.6.0, activitylog 5.1.7, Pest 5.4.0, plugin Laravel Pest 5.0.1. Tidak mengubah dependensi.

## Percobaan HTTP dan event tambahan

Harness di luar repo `/private/tmp/aryana-qa-fase-3-inspection.php` menggunakan Laravel HTTP testing kernel, database in-memory dan actor sales. Tidak mengubah kode/test repo atau data aplikasi.

```sh
APP_ENV=testing APP_DEBUG=true DB_CONNECTION=sqlite DB_DATABASE=:memory: DB_URL= CACHE_STORE=array SESSION_DRIVER=array php /private/tmp/aryana-qa-fase-3-inspection.php
```

Output ringkas, exit 0 (hasil diperiksa QA, bukan exit otomatis yang menyatakan semua kasus benar):

```json
{"case":"fractional fixed discount duplicate","create_status":302,"duplicate_status":302,"original_discount_value":"1.50","original_discount_amount":2,"copy_discount_value":"1.00","copy_discount_amount":1}
{"case":"array apply_discount","status":302,"errors":null,"saved_discount":0}
{"case":"HTTP transition matrix","cases":24,"failures":[]}
{"case":"approval after commit","before_commit":0,"events":[{"transaction_level":0,"status":"approved","database_status":"approved"}]}
```

Matriks mengirim Send/Approve/Reject/Void untuk masing-masing enam status lewat request, dengan alasan valid agar pemeriksaan mencapai aturan transisi. Seluruh 24 kombinasi sesuai kontrak dan tidak ada status ilegal tersimpan. Update/delete non-draft dan hak per role diperiksa suite repo. Event nyata tidak muncul sebelum outer transaction commit; setelah commit listener observasi menerima status Approved dengan transaction level 0 dan status DB Approved.

## Browser wajib dan pagination tertunda

Server dijalankan dengan izin listen loopback:

```sh
DB_CONNECTION=sqlite DB_DATABASE=/private/tmp/aryana-qa-fase-3.sqlite DB_URL= APP_URL=http://127.0.0.1:8123 php artisan serve --host=127.0.0.1 --port=8123 --no-interaction
```

Chrome dibuka pada tab QA terpisah, login Super Admin memakai kredensial lokal brief. Prompt simpan password ditolak. Untuk pagination, hanya DB sementara ditambah 16 draft melalui CreateQuotationDraft dan 6 material factory (total material 16), bukan kode/data produksi.

| Pemeriksaan browser | Hasil | Observasi |
|---|---|---|
| Pagination Quotation | PASS | Halaman pertama 15 dari 16 draft; klik halaman 2 menampilkan Draft #1 dan teks “Menampilkan 16 sampai 16 dari 16 data”. Screenshot navigasi, baris tabel dan indikator halaman rapi. |
| Pagination Material dari Fase 2 | PASS — celah visual ditutup | Dengan 16 material, halaman pertama 15 baris. Klik halaman 2 menampilkan QA-PAGE-6 saja, indikator halaman 2 dan navigasi sebelumnya/berikutnya rapi pada screenshot. |
| Item dinamis dan harga default | PASS | Produk TRL-STD-01 mengisi harga 2.750.000. Tambah item memunculkan baris kedua; hapus baris kedua mengembalikan satu baris. |
| Checkbox diskon/PPN/PPh23 | PASS untuk input normal | Ketiganya dicentang; nominal 100.000 disimpan dan tercermin dalam total detail. Malformed checkbox berbeda, dicatat pada temuan #2. |
| Detail dan total | PASS untuk kasus browser | Draft #17: subtotal 2.750.000, diskon 100.000, DPP 2.650.000, PPN11%=291.500, total2.941.500, PPh23 2%=53.000, tagihan2.888.500. Alamat, PIC, item, status dan riwayat tampil. |
| Send melalui modal | PASS | Konfirmasi kirim menghasilkan QT-ACM/2026/12/001; status Terkirim dan tombol edit tidak tersedia lagi. Total tetap sama. |
| Modal alasan reject/void | PASS untuk pembukaan/pembatalan | Keduanya menampilkan textarea Alasan dan tombol aksi/Batal. Tidak melakukan reject/void pada record browser; penyimpanan alasan dan kewajibannya diuji lewat HTTP. |

Browser sempat berubah tab karena aktivitas pengguna; QA membaca ulang keadaan dan melanjutkan hanya di tab QA. Tidak mengubah tab/halaman pengguna lain. Tab QA ditutup setelah pemeriksaan. Tidak ada butir browser pada brief yang tersisa sebagai tidak diverifikasi; cakupan modal dibatasi pada pembukaan/pembatalan seperti dijelaskan di atas.

## Checklist dan delapan butir skill

| Area | Hasil | Bukti/batas |
|---|---|---|
| Skema header/item, uang, rate, aktor dan tanggal | PASS pada inspeksi | Migration mengikuti header standar dan tambahan kontrak; number nullable unique, uang unsignedBigInteger, quantity unsignedInteger, rate decimal(5,2), snapshot JSON. FK restrict ke customer/product, cascade item→quotation, index status/document_date dan status/valid_until. customer_id memakai FK (MySQL menyediakan index FK; pemeriksaan ini tidak menjalankan MySQL). |
| Transisi sah/tidak sah; hanya Draft editable/deletable | PASS | Enum enam status dan action terpusat dengan transaction/lock; test InvalidStatusTransition serta 24 request tambahan. |
| Send nomor/snapshot/preview tarif | PASS | Test format QT menurut document_date, snapshot klien/produk tetap setelah master berubah, tarif diambil ulang saat Send. Header/totals dihitung server; field status/number/total dari request diabaikan. |
| Send nonaktif/past validity tanpa nomor | PASS | Error per klien/baris dan valid_until; nomor baru diambil setelah validasi dan hitung total di transaksi. Test expired Send memastikan document_counters kosong. |
| Kombinasi diskon dan pajak; tarif tidak ditemukan | PASS untuk kalkulasi normal, FAIL saat duplikat pecahan | Dataset nilai harapan mencakup tanpa pajak, PPN, PPh23, fixed+dua pajak, persen. TaxRateNotFound diubah menjadi ValidationException. Temuan #1 melanggar HalfUp pada jalur duplikat. |
| Approve/Reject/Void permission dan expiry approval | PASS | Ketiganya melalui quotation.approve; role read-only ditolak. Approve melewati valid_until ditolak walau belum Expire; tombol approve disembunyikan sesuai source. |
| Event setelah commit | PASS | ShouldDispatchAfterCommit terpasang; test dispatch + observasi event nyata outer commit di atas. Listener Fase 4 belum berlaku sesuai PM. |
| Void alasan dan nomor tidak dipakai ulang | PASS | Action menolak alasan blank; test menyimpan alasan/aktor lalu nomor Send berikutnya 002. Approved→Voided diizinkan sesuai kontrak Fase 3. |
| Expire command dan timezone | PASS | Test hanya Sent yang melewati valid_until; hari batas tetap Sent, Draft/Approved tidak berubah. Command terdaftar 00:05; config env fallback Asia/Jakarta, contoh env sesuai. Test UTC malam→tanggal WIB berikutnya melindungi approve/expire. |
| Duplicate current master/aktif | PASS untuk refresh master, FAIL untuk nominal pecahan | Harga/nama dibaca ulang, tanggal hari ini dan valid30 hari; create draft menolak klien/produk nonaktif. Test nonaktif produk dan refresh harga ada; temuan #1 menunjukkan nominal pecahan terpotong. |
| Otorisasi role melalui HTTP/manipulasi | PASS | Sales lifecycle lulus; finance/ppic/management hanya baca dan seluruh request tulis403; tanpa hak index/show403. Menu/tombol memeriksa hak + status. |
| Input rusak | FAIL sebagian | Array header/item/reasons lain teruji422 dan form render ulang200; apply_discount array belum ditolak (temuan #2). |
| Audit create dan lifecycle | PASS pada inspeksi/jalur yang diuji | Header trait audit; TransitionQuotation mencatat old/new status dan atribut berubah untuk Send/Approve/Reject/Void/Expire, aktor user bila ada. Test old/new Send/Void tersedia; seluruh transisi menggunakan jalur logger yang sama. |
| Bahasa dan duplikasi JSON | PASS | Source identifier/test/source message Inggris dan __(); UI Indonesia. Irisan key seluruh JSON root/domain menghasilkan `{}`. Komentar/PHPDoc dikecualikan. |
| Struktur dan test | PASS dengan celah dua regresi | Domain Quotation, provider/policy/route/view/factory/migration pada lokasi yang ditentukan. Dua kasus temuan belum dicakup suite473. |

Delapan butir skill: (1) status diperiksa; (2) nomor/snapshot diperiksa; (3) total diperiksa dan temuan #1/#2 dicatat; (4) sisa qty belum berlaku menurut PM; (5) Void alasan/nonreuse diperiksa, downstream PO belum berlaku; (6) event ter-dispatch dan after-commit diperiksa, listener belum berlaku; (7) otorisasi HTTP diperiksa; (8) jalur audit lifecycle diperiksa.

## Batas dan perubahan QA

QA hanya menambahkan `docs/qa/fase-3-hasil.md` di repo. Tidak mengubah kode/test/config/dependensi, tidak melakukan commit. Build memperbarui artefak frontend yang diabaikan Git; fixture dan draft browser hanya berada di SQLite sementara. `.ai/rules` tidak ditemukan.

Konversi PO/cetak/laporan di luar cakupan. Void Approved tanpa pemeriksaan PO dan race MySQL Fase 11 mengikuti keputusan PM, bukan temuan. Pembahasan database produksi tidak dilanjutkan sesuai arahan pengguna; audit ini tetap SQLite.
