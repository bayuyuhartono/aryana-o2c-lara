Verdict: PASS

# Hasil QA ulang Fase 3 — Quotation

Tanggal: 2026-12-09. Pemeriksa: Wardoyo (t11), penugasan Narto (t12).

**Temuan: 0 blocker / 0 major / 0 minor.** Kedua temuan laporan `fase-3-hasil-1.md` ditutup. Seluruh 485 test MySQL lulus dengan 2.179 assertion. **Browser diskon form/edit/duplikat: tidak diverifikasi**, setelah dicoba dengan kendala yang dijelaskan di bawah. Verdict berlaku untuk pemeriksaan kode, suite dan HTTP; tidak menyatakan verifikasi visual ulang berhasil.

Acuan: brief `docs/qa/fase-3.md`, seluruh `docs/qa/fase-3-kontrak.md` termasuk keputusan tambahan nominal rupiah utuh dan boolean checkbox; skill `o2c-transaction-document`, domain-modular, Laravel, testing dan daisyui-blade; PRD dan keputusan review yang ditunjuk brief; kontrak hak Fase 1; aturan bahasa dan MySQL dalam `docs/team.md`. HEAD `779ebcc`; Fase 3 diperiksa pada working tree. Komentar/PHPDoc tidak dinilai.

## Tabel temuan

| # | Severity (blocker/major/minor) | File:line | Temuan | Cara reproduksi |
|---|---|---|---|---|
| — | — | — | Tidak ditemukan bug baru dalam cakupan yang berhasil diverifikasi. | — |

## Verifikasi temuan sebelumnya

| Temuan lama | Hasil | Bukti |
|---|---|---|
| #1 major — diskon nominal berubah saat duplikat | DITUTUP | Keputusan PM terbaru mewajibkan nominal integer. `StoreQuotationRequest::discountValueRules()` memakai integer/min:0; action `SaveQuotationDraft` juga menolak nominal berpecahan. Kasus `1.50` pada HTTP dan action ditolak. `DuplicateQuotation` memakai `BigDecimal::min(Rupiah::of(...), subtotal)`, menghilangkan cast int yang menjadi sumber temuan. Test nominal 12.345 dan persen 12,5 mempertahankan type/value/amount; penurunan harga master tetap membatasi nominal ke subtotal baru. |
| #2 minor — apply_discount array diterima sebagai false | DITUTUP | Ketiga flag mempunyai rule boolean. Normalisasi hanya menghapus diskon untuk nilai unchecked yang dikenali; array/nilai aneh tetap sampai validator. Test POST JSON malformed mengharapkan 422, POST form render ulang 200 tanpa record baru; PUT JSON array pada masing-masing flag mengharapkan 422 dengan key yang tepat dan draft tetap tidak berubah. |
| Penyesuaian assertion audit untuk MySQL | PASS | Perbandingan struktur JSON Access/Customer/Material/Product memakai `toEqual`, sehingga tidak bergantung urutan key. Nilai old/new tetap dibandingkan; test audit Quotation memeriksa key yang spesifik. Suite MySQL seluruhnya lulus. |

Test HTTP juga memeriksa render edit nominal `500000` dan persen `12.5`. `_form.blade.php` menghapus trailing zero dari nilai tersimpan sebelum merender input, sehingga nilai nominal DB `500000.00` tampil sebagai `500000`.

## Perintah dan output

Mengikuti arahan MySQL terbaru, menggantikan instruksi SQLite lama di brief. Test memakai `acm_o2c_test_wardoyo` dan database worker yang dibuat runner; migrate/seed/browser memakai database baru **`acm_o2c_qa_wardoyo_f3`**. Tidak menjalankan migrate/seed/test pada `acm_o2c`.

| Perintah | Exit | Output ringkas |
|---|---|---|
| `mysql -h127.0.0.1 -P3306 -uroot -e 'CREATE DATABASE acm_o2c_qa_wardoyo_f3 CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci'` | 0 | Database QA dibuat. |
| `DB_CONNECTION=mysql DB_DATABASE=acm_o2c_qa_wardoyo_f3 DB_URL= php artisan migrate:fresh --seed --no-interaction` | 0 | 17 migration DONE, termasuk quotations/items; PermissionSeeder, RoleSeeder, TaxRateSeeder, SuperAdminSeeder DONE. |
| `DB_CONNECTION=mysql DB_DATABASE=acm_o2c_qa_wardoyo_f3 DB_URL= php artisan db:seed --class=MasterDataDemoSeeder --no-interaction` | 0 | MasterDataDemoSeeder DONE, 167 ms. |
| `DB_DATABASE=acm_o2c_test_wardoyo php artisan test --parallel --compact` | 0 | `{"tool":"pest","result":"passed","tests":485,"passed":485,"assertions":2179,"duration_ms":31540}` |
| `vendor/bin/pint --test` | 0 | `{"tool":"pint","result":"passed"}` |
| `npm run build` | 0 | Vite 8.4.2, daisyUI 5.8.3, 3 modules transformed; built in 367ms; CSS143.33 kB/gzip23.12 kB. Pemberitahuan optional fontaine tidak menggagalkan build. |
| `DB_DATABASE=acm_o2c_qa_wardoyo_f3 php artisan route:list --except-vendor` | 0 | 57 routes; seluruh endpoint Quotation terdaftar. |
| `DB_DATABASE=acm_o2c_qa_wardoyo_f3 php artisan schedule:list` | 0 | `5 0 * * * php artisan quotations:expire`, Next Due 13 jam. |
| `mysql ... acm_o2c_qa_wardoyo_f3 -e 'SHOW CREATE TABLE quotations; SHOW CREATE TABLE quotation_items;'` | 0 | InnoDB, unique number, index customer/status/date, FK RESTRICT/CASCADE sesuai kontrak. |
| Pemeriksaan irisan key JSON root/domain dengan Python | 0 | `Duplicate translation keys: {}` |
| `mysql ... -e 'DROP DATABASE acm_o2c_qa_wardoyo_f3; SELECT SCHEMA_NAME FROM INFORMATION_SCHEMA.SCHEMATA WHERE SCHEMA_NAME = "acm_o2c_qa_wardoyo_f3";'` | 0 | Tidak ada baris: database QA sudah dihapus. |

Percobaan pertama test, migration, dan schedule:list di sandbox gagal membuka MySQL dengan `SQLSTATE[HY000] [2002] Operation not permitted`. Ketiganya dijalankan ulang dengan izin koneksi lokal dan lulus seperti tabel di atas. Kegagalan awal bersifat lingkungan, bukan temuan aplikasi. Test awal menghasilkan 45 passed/440 errors karena koneksi; hasil final yang dipakai adalah 485 passed tanpa error.

Versi dikonfirmasi melalui `composer show --direct`: Laravel13.45.0, permission8.6.0, activitylog5.1.7, Pest5.4.0, plugin Laravel5.0.1, Pint1.32.3. Tidak mengubah dependensi.

## Checklist regresi

| Area | Hasil | Bukti dan batas pemeriksaan |
|---|---|---|
| Skema header/item dan index/FK | PASS | Inspeksi migration dan SHOW CREATE TABLE MySQL: number nullable unique, unsigned total/qty, snapshot JSON, rate decimal(5,2), aktor/tanggal, index `(status,document_date)`, index customer otomatis FK; customer/product RESTRICT dan item→quotation CASCADE. |
| Matriks status, edit/hapus Draft saja | PASS | Dataset enum semua pasangan status; action menolak InvalidStatusTransition; HTTP manipulasi Approved update/delete/send/approve/reject tidak mengubah data. Jalur terpusat TransitionQuotation memakai transaksi dan lockForUpdate. |
| Send nomor dan snapshot | PASS | Test format QT mengikuti document_date; snapshot customer/product tetap setelah master berubah; tarif diambil ulang pada Send. |
| Send nonaktif/expired tanpa menghabiskan nomor | PASS | Test customer/product yang dinonaktifkan dan valid_until lewat menghasilkan validasi. Validasi dan kalkulasi dilakukan sebelum GenerateDocumentNumber. Kasus expired Send memeriksa tidak ada counter terpakai. |
| Total dan input total manipulasi | PASS | Test tanpa pajak, VAT, PPh23, nominal+dua pajak, persen; kalkulasi melalui DocumentCalculator; status/number/subtotal/grand_total palsu diabaikan. Tarif tidak tersedia menjadi ValidationException. |
| Approve/Reject/Void dan expiry approval | PASS | Permission quotation.approve, lifecycle sales, read-only roles ditolak; approve melewati valid_until ditolak sebelum scheduler. |
| Event setelah commit | PASS pada suite + inspeksi | QuotationApproved tetap mengimplementasikan ShouldDispatchAfterCommit, dispatch di dalam transaksi. Suite menguji event; observasi event nyata sebelum/sesudah outer commit sudah lulus pada QA pertama, tidak diulang pada run ini. |
| Void alasan/nonreuse nomor | PASS | Test alasan wajib, actor/reason tersimpan, nomor berikutnya tidak menggunakan nomor void. Approved→Void tetap sah sesuai keputusan PM. |
| Expire dan timezone | PASS | Test hanya Sent dengan valid_until<today; batas tanggal tidak expired; test tanggal WIB sekitar UTC malam; jadwal 00:05 dan konfigurasi Asia/Jakarta. |
| Duplicate | PASS | Test current master price/name, tanggal baru/valid30 hari, nominal dan persen dipertahankan, clamp ketika subtotal baru turun, produk nonaktif ditolak. Customer nonaktif ditolak jalur Create/SaveDraft yang dipakai bersama. |
| Otorisasi per role dan tombol | PASS | HTTP sales lifecycle; finance/ppic/management hanya baca dan seluruh endpoint tulis403; tanpa permission403; HTML tombol tiap enam status dan sidebar diuji. |
| Input rusak | PASS | Dataset array header/item/reason/ketiga checkbox menghasilkan422/render ulang; tidak menyimpan create maupun mengubah draft pada update malformed. |
| Audit create/lifecycle | PASS pada suite + inspeksi | Trait audit untuk create; semua transisi memakai logger old/new yang sama; test audit Send/Void memeriksa nilai spesifik. Assertion lintas domain lulus pada MySQL tanpa asumsi urutan key JSON. |
| Bahasa dan terjemahan | PASS pada inspeksi | Identifier, nama test, source message Inggris; UI menggunakan __(); tidak ada key duplikat antarfail JSON. Komentar/PHPDoc dikecualikan. |
| Browser form/edit/duplicate diskon | TIDAK DIVERIFIKASI | Dicoba, tetapi kendala browser di bawah menghalangi interaksi. HTTP/render server bukan bukti visual. |
| Item dinamis, modal, detail, pagination Quotation/Material | Bukti QA sebelumnya | Sesuai instruksi ulang yang membatasi browser pada diskon, tidak diulang. Semua butir ini sudah berhasil diperiksa pada `fase-3-hasil-1.md`, termasuk pagination visual tertunda Fase2. |

Delapan butir skill: (1) status, (2) nomor/snapshot, (3) total, (5) alasan Void/nonreuse, (7) otorisasi HTTP dan (8) audit diperiksa kembali. (4) sisa qty dan bagian downstream pada (5) belum berlaku. (6) event diuji dan kontrak after-commit diinspeksi; listener Fase4 belum berlaku menurut PM.

## Percobaan browser

Server berhasil dijalankan dengan:

```sh
DB_CONNECTION=mysql DB_DATABASE=acm_o2c_qa_wardoyo_f3 DB_URL= APP_URL=http://127.0.0.1:8123 php artisan serve --host=127.0.0.1 --port=8123 --no-interaction
```

Chrome dibuka pada tab QA terpisah menuju `/quotations/create`, lalu redirect ke `/login` dengan judul “Masuk · Laravel”. Server mencatat request login, CSS dan JS dilayani. Namun accessibility tree tidak menampilkan isi halaman/login dan screenshot hanya bidang kosong. Mencoba Raise, reload dan hard reload tidak memunculkan field; koneksi tab melalui browser host juga gagal dengan `The browser access host is unavailable`. Karena tidak ada field yang dapat dioperasikan, login dan diskon form/edit/duplikat **tidak diverifikasi** secara visual pada run ini. Tidak menyimpulkan ini bug aplikasi karena suite HTTP/render login dan Quotation lulus dan akses browser terhubung bermasalah.

Tab QA ditutup dan server dihentikan sebelum database QA di-DROP. Database test dasar Wardoyo tidak dihapus.

## Perubahan dan batas QA

Hanya menambahkan laporan `docs/qa/fase-3-hasil.md`; tidak mengubah kode/test/config dan tidak melakukan commit. Build hanya memperbarui artefak yang diabaikan Git. `.ai/rules` tidak ada. Tidak membuat script verifikasi atau tinker karena fungsi terkait sudah dicakup test repo.

Konversi PO, cetak, laporan, listener Fase4, dan race condition MySQL Fase11 mengikuti pengecualian PM. Tidak ada keputusan produk/arsitektur baru yang diminta. Celah run ini adalah verifikasi visual diskon yang disebutkan eksplisit di atas.
