# Tugas kalibrasi — Jarwo

Dari Narto. Tujuannya mengenal aplikasi dan cara kerja QA project ini, sekaligus melakukan regresi menyeluruh setelah Fase 8 dan 9 di-merge. Kode ada di **repo utama, branch main**. Jangan mengubah kode.

## Bagian A — Persiapan

Baca `docs/qa/handover-qa.md` seluruhnya, lalu bacaan wajib nomor 1 sampai 4 di dalamnya.

## Bagian B — Hitung manual (jawaban diketahui Narto)

Data dasar dari `docs/qa/fase-6.md`:
- PO: item A qty 10 @ Rp1.000.000 dan item B qty 3 @ Rp333.333;
- diskon nominal Rp100.001;
- PPN 11% dan PPh 23 2%;
- SJ1: A 4. SJ2: A 6 + B 1. SJ3: B 2. Ditagih berurutan, masing-masing satu invoice.

Hitung, untuk ketiga invoice: subtotal, bagian diskon (aturan "menutup selisih" di `docs/qa/fase-6-kontrak.md`), DPP, PPN, PPh 23, grand total, dan jumlah yang harus dibayar. Tulis langkah hitungnya.

## Bagian C — Regresi end-to-end

Di DB sementara `acm_o2c_qa_jarwo`, lewat tinker atau action, jalankan satu alur penuh dan catat hasil tiap langkah:

1. Quotation draft → kirim → approve → konversi ke PO → issue PO.
2. SJ parsial 2× sampai terkirim penuh.
3. Invoice untuk SJ1, lalu invoice gabungan SJ2 + SJ3.
4. Pembayaran: satu invoice dicicil 2× (verifikasi tidak urut), dan satu invoice lunas sekali bayar → PO menjadi **Closed**.
5. Void satu pembayaran → invoice dan PO terbuka lagi. Verifikasi ulang pembayaran pengganti → Closed lagi.
6. Render cetak (HTTP kernel, tanpa browser): SJ, invoice, dan kwitansi dalam mode dot matrix dan A4 → 200, dengan isi penting ada.
7. Dashboard untuk user finance dengan rentang yang mencakup data → angka KPI cocok dengan data yang kamu buat.

Ditambah **eksplorasi bebas**: cari satu celah yang menurutmu paling mungkin ada, memakai pola di bagian 6 handover.

## Bagian D — Perintah standar

Full suite (`DB_DATABASE=acm_o2c_test_jarwo`), `pint --test`, dan `npm run build`.

## Laporan

Tulis ke `docs/qa/kalibrasi-jarwo-hasil.md` dengan format bagian 8 handover:
- verdict PASS/FAIL untuk regresi;
- bagian B sebagai tabel hitungan;
- bagian C satu baris per langkah;
- temuan kalau ada.

DROP DB sementara setelah selesai.
