# Brief QA — Fase 4 Purchase Order

Untuk: Wardoyo (QA). Dari: Narto.

## Acuan

- `docs/qa/fase-4-kontrak.md` (mengikat, **termasuk bagian revisi kontrak tentang baseline** dan poin tambahannya);
- skill `o2c-transaction-document`;
- `docs/team.md` (bagian Database dan test, serta bahasa).

**Jangan mengubah kode.** HEAD `bde339f`; kode Fase 4 ada di working tree.

## Perintah

```
DB_DATABASE=acm_o2c_test_wardoyo php artisan test --parallel --compact
vendor/bin/pint --test
npm run build
```

- Untuk skenario manual, pakai database sementara `acm_o2c_qa`: `migrate:fresh --seed`, lalu `MasterDataDemoSeeder`. Hapus setelah selesai.
- Laporan dibuat **ringkas**: tabel temuan, hasil tiap skenario (PASS/FAIL dalam satu baris), dan output perintah.

## Skenario wajib

Jalankan lewat HTTP atau tinker di database QA. Satu baris laporan per skenario.

### Konversi

- **K1.** Konversi Quotation Approved → muncul draft PO dengan item, harga, diskon, flag pajak, dan termin yang sama, BOM terisi dari template, dan status QT menjadi `Converted`.
- **K2.** Konversi QT yang sama untuk kedua kalinya → ditolak.
- **K3.** Void atau Reject pada QT `Converted` → ditolak.
- **K4.** Hapus draft PO hasil konversi sebagai **sales** → QT kembali menjadi `Approved`. Ulangi dengan issue lalu void PO → QT juga kembali menjadi `Approved`.

### Issue

- **I1.** Issue → nomor `PO-ACM/YYYY/MM/XXX`, ada snapshot, serta `material_cost_total` dan margin tampil benar (hitung manual satu contoh).
- **I2.** Klien atau produk dinonaktifkan sebelum issue → ditolak, dan nomor tidak terpakai.

### Sinkronisasi master

Lakukan sebagai **ppic** (punya `material.sync_master`):

- **S1.** Buat draft, lalu naikkan harga material di master lewat "Ubah harga", lalu issue PO **tanpa** mengubah apa pun → master **tidak** kembali ke harga lama.
- **S2.** Ubah harga satu material di BOM PO dan centang sinkron → issue → `latest_price` berubah, history bersumber PurchaseOrder dengan reference PO.
- **S3.** Ubah takaran di BOM PO dan centang sinkron → template BOM produk berubah.
- **S4.** Ubah takaran di BOM PO, lalu ubah template produk lewat halaman produk (simulasi orang lain), lalu issue → **ditolak** dengan pesan muat ulang. Klik "Muat ulang BOM dari template" → issue berhasil.
- **S5.** Tidak dicentang → master tidak berubah.
- **S6.** Sebagai **sales** (tanpa `sync_master`), kirim request dengan `sync_bom_to_master=1` dan harga BOM diubah → master tidak berubah, dan info "tidak dijalankan" tampil.
- **S7.** Dua item dengan produk yang sama, keduanya dicentang, dengan BOM berbeda → ditolak. Dua item dengan produk berbeda memberi harga berbeda untuk material yang sama → ditolak.
- **S8.** Setelah S2 dan S3, ubah master lagi → snapshot BOM di PO lama tidak berubah.

### Revisi

Pakai factory atau tinker untuk mengisi `delivered_quantity` dan `invoiced_quantity`:

- **R1.** Revisi qty → nomor tampil `-REV1`, versi lama bisa dilihat dengan isi lengkap, dan ID item tidak berubah.
- **R2.** Submit ulang form revisi tanpa perubahan (termasuk diskon `10` vs `10.00`) → ditolak, revisi tidak naik.
- **R3.** `delivered_quantity=5`, revisi qty menjadi 4 → ditolak. Hapus item itu → ditolak.
- **R4.** `invoiced_quantity>0`: ubah harga item → ditolak. Ubah diskon atau flag pajak → ditolak.
- **R5.** Revisi tanpa alasan → ditolak.
- **R6.** Void PO dengan `delivered_quantity>0` → ditolak.

### Otorisasi

Ikuti matrix Fase 1. Sales sekarang punya `purchase_order.delete`.

- **A1.** `ppic` bisa membaca dan mengedit (`update`, termasuk BOM), tetapi tidak bisa create atau void.
- **A2.** `finance` dan `management` hanya bisa membaca.
- **A3.** User tanpa hak mendapat 403 di semua route, termasuk route `quotations/{quotation}/purchase-order`.

### Input rusak

- **M1.** Nilai array di field header, item, baris BOM, checkbox sinkron, dan `reason` → 422 atau render ulang, tidak pernah 500.

### Browser

UI ini baru dan belum pernah dicek, jadi bagian ini wajib:

- **B1.** Panel BOM per item bisa dibuka dan ditutup, dan tombol tambah/hapus baris material bekerja.
- **B2.** Memilih produk di baris baru mengisi BOM dan harga dari template.
- **B3.** Tombol "Muat ulang BOM dari template" bekerja.
- **B4.** Halaman detail PO menampilkan HPP dan margin, riwayat revisi, dan isi versi lama.
- **B5.** Tombol "Buat PO" ada di Quotation Approved, dan link ke PO ada di Quotation Converted.

## Catatan PM (jangan dilaporkan sebagai bug)

- `delivered_quantity` dan `invoiced_quantity` baru benar-benar terisi di Fase 5 dan 6. Di fase ini cukup diuji lewat factory.
- Celah kecil baseline antara form dibuka dan disimpan sudah diterima.
- Sinkronisasi dipanggil langsung (tidak lewat event); itu pengecualian yang sudah disetujui.

## Laporan

Tulis ke `docs/qa/fase-4-hasil.md`.
