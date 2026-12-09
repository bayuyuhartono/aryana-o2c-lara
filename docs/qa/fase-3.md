# Brief QA — Fase 3 Quotation

Untuk: Wardoyo (QA). Dari: Narto (PM sekaligus lead architect).

## Acuan

- `docs/qa/fase-3-kontrak.md` (mengikat, termasuk "Keputusan tambahan");
- skill `.claude/skills/o2c-transaction-document/SKILL.md`, terutama 8 butir test wajib;
- PRD §3.1, §3.2, dan §4 Tahap 1;
- keputusan #1, #3, #4, dan #8;
- kontrak Fase 1 untuk hak akses;
- `docs/team.md` untuk bahasa (komentar tidak diperiksa).

**Jangan mengubah kode.** Fase 0–2 sudah di-commit (HEAD `779ebcc`). Kode Fase 3 ada di working tree.

## Yang dijalankan

```
php artisan migrate:fresh --seed && php artisan db:seed --class=MasterDataDemoSeeder   # pakai SQLite sementara
php artisan test --compact
vendor/bin/pint --test
npm run build
php artisan route:list --except-vendor
php artisan schedule:list
```

## Checklist

### Skema
- [ ] Kolom sesuai skill dan kontrak.
- [ ] Index `(status, document_date)`, `customer_id`, dan FK `restrict` ke customer dan product ada.
- [ ] `number` unik dan bernilai null saat draft.

### Status
- [ ] Setiap transisi sah berjalan dan setiap transisi tidak sah ditolak (`InvalidStatusTransition`), termasuk lewat request yang dimanipulasi.
- [ ] Hanya Draft yang bisa diedit dan dihapus.

### Send
- [ ] Nomor `QT-ACM/YYYY/MM/XXX` dibuat berdasarkan `document_date`.
- [ ] Snapshot klien, produk, dan tarif tidak berubah walaupun master diubah setelahnya.
- [ ] Send ditolak tanpa memakai nomor kalau klien atau produk nonaktif, atau `valid_until` sudah lewat.

### Total
- [ ] Hasil sesuai `DocumentCalculator` untuk berbagai kombinasi diskon nominal/persen, PPN, dan PPh 23.
- [ ] Total yang dikirim dari request diabaikan.
- [ ] Tarif yang tidak ditemukan menghasilkan error validasi, bukan 500.

### Approve, Reject, Void
- [ ] Ketiganya butuh `quotation.approve`.
- [ ] Approve ditolak kalau sudah lewat `valid_until`.
- [ ] Event `QuotationApproved` ter-dispatch setelah commit.
- [ ] Void wajib mengisi alasan dan nomornya tidak dipakai ulang.

### Expire dan timezone
- [ ] `quotations:expire` hanya mengubah quotation Sent yang sudah lewat masa berlaku.
- [ ] Command terjadwal pukul 00:05.
- [ ] Timezone `Asia/Jakarta`: "hari ini" di sekitar tengah malam WIB benar.

### Duplicate
- [ ] Hasilnya draft baru dengan harga dari master.
- [ ] Gagal dengan pesan jelas kalau klien atau produk sumber nonaktif.

### Otorisasi per role
- [ ] `sales`: semua aksi.
- [ ] `finance`, `ppic`, dan `management`: hanya baca.
- [ ] User tanpa hak mendapat 403.
- [ ] Tombol mengikuti status dan hak.

### Input rusak
- [ ] Nilai array di field atau item menghasilkan 422 atau render ulang, bukan 500.

### Audit
- [ ] Create, send, approve, reject, void, dan expire tercatat dengan nilai lama dan baru.

### Bahasa
- [ ] Identifier, nama test, dan pesan exception berbahasa Inggris.
- [ ] Teks UI lewat `__()`.
- [ ] Tidak ada key duplikat antar file lang JSON.

### Browser (wajib)
- [ ] Baris item dinamis: tambah dan hapus baris, dan memilih produk mengisi harga default.
- [ ] Checkbox diskon dan pajak.
- [ ] Modal alasan untuk void dan reject.
- [ ] Tampilan detail dan total.
- [ ] **Pagination visual** (dibawa dari Fase 2): buat lebih dari 15 data di DB sementara, lalu cek tampilan pagination di quotation **dan** di material.

Kalau browser tidak bisa dipakai, tulis "tidak diverifikasi".

## Catatan keputusan PM (jangan dilaporkan sebagai bug)

- Butir skill nomor 4 (sisa qty) dan nomor 6 (listener) belum berlaku untuk Quotation. Untuk event, cukup diuji bahwa event ter-dispatch.
- Void quotation Approved masih diizinkan. Pemblokiran untuk quotation yang sudah dikonversi ke PO masuk Fase 4.
- Uji race condition di MySQL masuk Fase 11.
- Tombol "Tandai Disetujui" disembunyikan kalau masa berlaku sudah lewat.
- Kata umum dokumen (Customer, Product, Total, status) ada di `lang/id.json` root.

## Laporan

Tulis ke `docs/qa/fase-3-hasil.md` dengan format yang sama.
