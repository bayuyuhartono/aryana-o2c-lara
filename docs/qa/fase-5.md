# Brief QA — Fase 5 Surat Jalan

Untuk: Wardoyo (QA). Dari: Narto.

## Acuan

- `docs/qa/fase-5-kontrak.md` (mengikat, termasuk bagian "Deviasi yang disetujui");
- skill `o2c-transaction-document`;
- `docs/team.md`.

**Jangan mengubah kode.** HEAD `374ce42`; kode Fase 5 ada di working tree.

## Perintah

```
DB_DATABASE=acm_o2c_test_wardoyo php artisan test --parallel --compact
vendor/bin/pint --test
npm run build
```

- Untuk skenario manual, pakai database sementara `acm_o2c_qa`: `migrate:fresh --seed`, lalu `MasterDataDemoSeeder`. Hapus setelah selesai.
- Laporan dibuat ringkas: tabel temuan, satu baris per skenario, dan output perintah.

## Skenario wajib

Siapkan dulu PO Issued dengan 2 item: A qty 100 dan B qty 10.

### Parsial dan sisa

- **D1.** SJ#1: A 40 → issue → nomor `SJ-ACM/YYYY/MM/XXX`, detail PO menampilkan A terkirim 40 dan sisa 60, status `PartiallyDelivered`.
- **D2.** SJ#2: A 60 dan B 10 → `FullyDelivered`. Tombol "Buat Surat Jalan" hilang dari detail PO.
- **D3.** Buat SJ lagi lewat request langsung → ditolak.

### Berebut sisa

- **D4.** PO baru dengan A qty 10. Buat dua draft, masing-masing A 10. Issue draft pertama → sukses. Issue draft kedua → ditolak dengan error per baris, dan **nomor counter tidak terpakai** (cek tabel counter atau nomor SJ berikutnya).
- **D5.** Qty sisa + 1 lewat request yang dimanipulasi → ditolak, baik saat simpan draft maupun saat issue.
- **D6.** Baris dengan qty 0 dibuang. SJ dengan semua baris 0 → ditolak.

### Void

- **D7.** Void SJ#1 (wajib alasan; permission `delivery.approve`, yaitu ppic) → sisa A kembali naik 40, dan `delivery_status` turun ke `PartiallyDelivered`. Void semua SJ → `NotDelivered`.
- **D8.** SJ dengan `invoice_status = Invoiced` (set lewat tinker) → void ditolak.

### Integrasi dengan PO

- **D9.** Revisi PO: qty A di bawah total terkirim → ditolak. Void PO yang punya SJ Issued → ditolak.
- **D10.** Draft SJ merujuk item B, lalu revisi PO menghapus item B (belum terkirim) → revisi sukses, lalu issue draft SJ ditolak dengan pesan "item sudah tidak ada".
- **D11.** PO Draft atau Voided → tidak bisa membuat SJ (tombol tidak ada dan request langsung ditolak).

### Konten

- **D12.** Halaman detail dan form SJ **tidak menampilkan harga**. Snapshot klien dan alamat kirim tersimpan saat issue; mengubah alamat klien sesudahnya tidak mengubah SJ.
- **D13.** Audit log mencatat issue dan void SJ, serta perubahan `delivery_status` di PO.

### Otorisasi

- **A1.** `ppic`: semua aksi SJ.
- **A2.** `sales`, `finance`, `management`: hanya baca.
- **A3.** User tanpa hak: 403 di semua route SJ, termasuk `purchase-orders/{po}/delivery-notes/create`.

### Input rusak

- **M1.** Nilai array di field header, qty item, `purchase_order_item_id` milik PO lain, dan `reason` → 422 atau render ulang, tidak pernah 500.

### Browser

UI baru, jadi bagian ini wajib:

- **B1.** Detail PO: kolom terkirim dan sisa, tombol "Buat Surat Jalan", dan link "Lihat Surat Jalan" (membuka index yang sudah tersaring).
- **B2.** Form SJ: qty kirim default = sisa, dan bisa diubah.
- **B3.** Index SJ: filter status, `invoice_status`, dan PO bekerja.
- **B4.** Detail SJ: tombol mengikuti status, dan modal void bekerja.

## Catatan PM (jangan dilaporkan sebagai bug)

- `invoice_status` baru benar-benar terisi di Fase 6. Di fase ini cukup diuji lewat tinker atau factory.
- Event update ke PO sengaja tidak after-commit; itu keputusan arsitektur.
- Item SJ tidak punya kolom satuan.

## Laporan

Tulis ke `docs/qa/fase-5-hasil.md`.
