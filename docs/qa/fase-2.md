# Brief QA — Fase 2 Master Data

Untuk: Wardoyo (QA). Dari: Narto (PM sekaligus lead architect).

## Acuan

- `docs/qa/fase-2-kontrak.md` (mengikat, termasuk bagian UI dan aturan material nonaktif);
- PRD §5.1 dan keputusan #7 dan #11 di `docs/prd-review.md`;
- kontrak Fase 1 untuk hak akses per role;
- `docs/team.md` untuk standar bahasa (bahasa komentar **tidak** diperiksa);
- skill di `.claude/skills/`.

**Jangan mengubah kode.**

## Cakupan

Domain `Customer`, `Material`, dan `Product`, plus perubahan pendukungnya:
- `Shared`: `RecordInUse`, `DeleteUnusedRecord`, `UniqueCode`;
- komponen `ui.*` baru;
- sidebar Master Data;
- pemindahan kata umum ke `lang/id.json` root.

## Yang dijalankan

```
php artisan migrate:fresh --seed   # pakai DB SQLite sementara
php artisan db:seed --class=MasterDataDemoSeeder
php artisan test --compact
vendor/bin/pint --test
npm run build
php artisan route:list --except-vendor
```

## Checklist

### Skema
- [ ] Tipe kolom sesuai kontrak: uang `unsignedBigInteger`, takaran dan stok `decimal(14,4)`.
- [ ] Kode unik dan disimpan dalam huruf besar.
- [ ] Ada `is_active`.
- [ ] FK: `restrict` dari BOM ke material, `cascade` dari BOM ke product, `cascade` dari history ke material.
- [ ] Index `(material_id, changed_at)` ada.

### Customer
- [ ] CRUD berjalan.
- [ ] NPWP disimpan sebagai digit dan ditampilkan dengan format.
- [ ] Opsi "alamat tagih sama dengan alamat kirim" bekerja.
- [ ] Toggle aktif dan hapus berjalan.

### Material
- [ ] Harga awal tercatat di history dengan sumber `Initial`.
- [ ] Form edit tidak bisa mengubah harga, termasuk kalau field harga dikirim manual.
- [ ] "Ubah harga" mencatat history dengan sumber `Manual` beserta user. Harga yang sama tidak menulis history.
- [ ] Riwayat harga tampil.
- [ ] `UpdateMaterialPrice` memakai `lockForUpdate` dan membaca harga lama dari baris DB (cukup inspeksi; race MySQL diuji di Fase 11).
- [ ] Material yang dipakai di BOM tidak bisa dihapus, dan pesannya tampil sebagai flash.

### Product dan BOM
- [ ] Editor BOM: tambah dan hapus baris.
- [ ] Material duplikat ditolak.
- [ ] Takaran harus > 0.
- [ ] Material nonaktif tidak bisa **ditambahkan**, tetapi baris lama dengan material nonaktif tetap bisa disimpan.
- [ ] Peringatan "BOM berisi material nonaktif" tampil.
- [ ] Peringatan "BOM belum diisi" tampil.
- [ ] Estimasi HPP benar: subtotal per baris dibulatkan, lalu dijumlah.
- [ ] Hapus produk ikut menghapus BOM-nya.

### Otorisasi (sesuai matrix default Fase 1)
- [ ] `ppic` punya CRUD penuh atas product dan material.
- [ ] `sales` bisa create/read/update customer, read product, dan **tidak** punya akses material (keputusan PM).
- [ ] `finance` dan `management` hanya bisa membaca.
- [ ] User tanpa hak mendapat 403.
- [ ] Tombol dan menu mengikuti hak.

### Audit
- [ ] Perubahan master tercatat di log `audit`.
- [ ] Perubahan BOM tercatat dengan isi lama dan baru.

### Bahasa
- [ ] Identifier, nama test, dan pesan exception berbahasa Inggris.
- [ ] Teks UI memakai `__()` dan tampil berbahasa Indonesia.
- [ ] Kata umum hanya ada di `lang/id.json` root, tidak duplikat di file domain.

### Browser (wajib, karena belum pernah dicek)
Jalankan aplikasi dengan `php artisan serve` dan `npm run build`, login sebagai Super Admin, lalu periksa:
- [ ] Editor BOM (JavaScript tambah/hapus baris) bekerja.
- [ ] Checkbox alamat tagih bekerja.
- [ ] Tampilan tabel, filter, dan pagination rapi.

Kalau QA tidak bisa membuka browser, tulis di laporan sebagai "tidak diverifikasi", bukan sebagai PASS.

### Test
- [ ] Setiap aturan di atas punya test perilaku.

## Catatan keputusan PM (jangan dilaporkan sebagai bug)

- `RecordInUse` untuk customer dan product diuji dengan mock, karena belum ada tabel dokumen yang mereferensikannya. Uji nyatanya di Fase 3–4.
- Peringatan material nonaktif di form dihitung saat halaman dimuat, tidak berubah langsung saat baris dihapus.
- `MasterDataDemoSeeder` sengaja tidak dipanggil dari `DatabaseSeeder`.

## Laporan

Tulis ke `docs/qa/fase-2-hasil.md` dengan format yang sama: Verdict, tabel temuan, dan output perintah.
