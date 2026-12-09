# Brief QA — Fase 6 Invoice

Untuk: Wardoyo (QA). Dari: Narto. Developer juga menulis setiap skenario di sini sebagai test di `tests/Feature/Invoice/InvoiceAcceptanceTest.php`, dengan nama test berawalan ID skenario.

## Acuan

- `docs/qa/fase-6-kontrak.md` (mengikat);
- skill `o2c-transaction-document`;
- `docs/team.md`.

**Jangan mengubah kode.**

## Perintah

```
DB_DATABASE=acm_o2c_test_wardoyo php artisan test --parallel --compact
vendor/bin/pint --test
npm run build
```

- Untuk skenario manual, pakai database sementara `acm_o2c_qa`. Hapus setelah selesai.
- Laporan ringkas: tabel temuan, satu baris per skenario, dan output perintah.

## Data dasar

- PO Issued dengan item A (qty 10, harga Rp1.000.000) dan item B (qty 3, harga Rp333.333).
- Diskon nominal **Rp100.001**.
- PPN 11% dan PPh 23 2% (snapshot PO).
- SJ1: A 4. SJ2: A 6 + B 1. SJ3: B 2. Semua Issued.

Hitung manual, tulis angkanya di laporan, lalu bandingkan.

## Skenario

### Pembentukan

- **V1.** Invoice dari SJ1 → item = A 4 × Rp1.000.000. Diskon = round(100.001 × 4.000.000 / 10.999.999). PPN dan PPh dihitung dari DPP. Nomor `INV-ACM/YYYY/MM/XXX`. `due_date` = tanggal + termin PO.
- **V2.** Invoice gabungan SJ2 + SJ3 → semua SJ tertagih, dan total diskon kedua invoice = Rp100.001 **persis**.
- **V3.** SJ dari PO lain di request yang dimanipulasi → ditolak.
- **V4.** SJ Draft, Voided, atau sudah Invoiced → ditolak.

### Berebut SJ

- **V5.** Dua draft memilih SJ1 → yang pertama terbit, yang kedua ditolak per SJ, dan nomor counter tidak terpakai.

### Void dan diskon menutup selisih

- **V6.** Terbitkan INV-a (SJ1), INV-b (SJ2), dan INV-c (SJ3). Void INV-b, lalu terbitkan INV-d (SJ2) → total diskon a + c + d = Rp100.001 persis, dan tidak ada diskon yang negatif atau melebihi subtotal invoicenya.
- **V7.** Void INV-a → SJ1 kembali Uninvoiced, `invoiced_quantity` A turun 4, dan detail PO menampilkan tombol "Buat Invoice" lagi.
- **V8.** Invoice dengan `paid_amount` > 0 (set lewat tinker) → void ditolak.

### Pajak

- **V9.** Tambahkan tarif PPN baru 12% yang berlaku hari ini, lalu terbitkan invoice → tetap 11% (snapshot PO).
- **V10.** PO tanpa PPN/PPh → invoice tanpa PPN/PPh.

### Integrasi

- **V11.** Setelah ada invoice: revisi PO yang mengubah harga A atau diskon → ditolak. Void SJ1 yang sudah ditagih → ditolak. Setelah invoice di-void, keduanya boleh.
- **V12.** Revisi PO menaikkan qty B (belum ditagih semua), lalu kirim dan tagih sisanya → total diskon semua invoice aktif = diskon PO persis.
- **V13.** PO Voided → tidak bisa membuat atau menerbitkan invoice.

### Jatuh tempo

- **V14.** `travelTo` melewati `due_date` → badge "Jatuh tempo" tampil dan filter jatuh tempo berfungsi. Invoice Voided tidak dihitung.

### Otorisasi dan input

- **A1.** `finance`: semua aksi invoice. `sales` dan `management`: hanya baca. `ppic` tidak punya hak invoice (sesuai kontrak Fase 1), jadi 403. User tanpa hak: 403 di semua route, termasuk `purchase-orders/{po}/invoices/create`.
- **M1.** Nilai array di header, `delivery_note_ids` berisi array bersarang atau ID asing, dan `reason` → 422 atau render ulang, tidak pernah 500.

### Browser

Kalau kuota cukup; kalau tidak, Narto yang cek:

- **B1.** Detail PO: tombol "Buat Invoice" dan "Lihat Invoice".
- **B2.** Form: checkbox SJ dan pratinjau total.
- **B3.** Detail invoice: rincian pajak, daftar SJ, dan modal void.

## Catatan PM (jangan dilaporkan sebagai bug)

- `paid_amount`, `PartiallyPaid`, dan `Closed` baru benar-benar terisi di Fase 7.
- Event sengaja tidak after-commit; ini pola yang sama dengan Fase 5.
- PPN dan PPh per invoice boleh selisih ±Rp1 dari PO.

## Laporan

Tulis ke `docs/qa/fase-6-hasil.md`.
