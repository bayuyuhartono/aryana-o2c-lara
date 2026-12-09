Verdict: PASS

# QA Fase 10 — Laporan & Export

Yono, branch `phase-10-integration`, HEAD `cf5ed5f`. **0 blocker / 0 major / 2 minor.**

**Catatan proses:** full suite dijalankan sekali memakai DB `acm_o2c_test_jarwo` (milik QA sebelumnya, karena brief lama) dan bukan `acm_o2c_test_yono`. Dampak: tidak ada, DB itu dipakai ulang oleh RefreshDatabase. Suite tidak diulang. Eksplorasi memakai `acm_o2c_qa_yono`, sudah di-DROP.

## Perintah dan output

`DB_DATABASE=acm_o2c_test_jarwo php artisan test --parallel --processes=3 --compact` → 1157 test lulus, 4669 assertion.

| Skenario | Hasil |
|---|---|
| L1 | PASS. Status masuk dan tidak masuk diuji di semua laporan: R1 (Draft/Voided dikecualikan, Sent/Approved/Converted/Rejected/Expired masuk), R2/R3/R4 (Draft, Voided, Closed sesuai definisi), R6, R8 (pending/rejected/voided), R9. Batas periode inklusif, total = Σ baris, dan YoY ada di R1/R4/R8/R9. Tidak ada yang LEMAH. |
| L2 | PASS. R4: PO1 jual 1.000.000−100.000=900.000, HPP 600.000, margin 300.000 (33,3%); PO2 500.000/200.000/300.000 (60%); total 1.400.000/800.000/600.000/42,857%. Output cocok. R7 (as-of 31/12): 0 hari → Belum jatuh tempo; 1 dan 30 → 1–30; 31 dan 60 → 31–60; 61 → >60. Total per bucket 400k/800k/800k/400k, cocok. |
| L3 | PASS. Pembayaran verified 100.000 muncul; voided 4.000 dan pending 1.000 tidak muncul. Subtotal metode 100.000 = total. Tanggal memakai `payment_date`. |
| L4 | PASS (R4, R7, R8). xlsx dibaca ulang: angka bertipe numerik, ada baris Total dengan label bertipe teks (`s`), termasuk R8 yang kolom pertamanya tanggal. PDF `application/pdf` untuk ketiganya. |
| L5 | PASS. finance dan management: tampil 200, xlsx 200, pdf 200. sales dan ppic: tampil 200, export 403. |
| L6 | PASS. 9 laporan × 10 input rusak (array untuk from/customer/status/compare/group_by/page, tanggal 2026-13-45, as_of tidak valid) di layar dan xlsx: tidak ada 500. Laporan dengan data kosong (2001-01-01) xlsx dan pdf: 200 untuk semua. format=csv → 302, key tidak dikenal → 404. |

## Temuan

1. **Minor.** `ReportFilterOptions.php` baris 44, 47, 48 memakai `filterOptions()[$criteria->status] ?? null` dengan nilai `null` sebagai key array. Di PHP 8.5 ini memicu `Deprecated: Using null as an array offset` pada setiap tampilan atau export yang memakai filter status, group_by, metode, atau jenis pajak tanpa nilai. Tidak merusak output, tetapi memenuhi log. Saran: cek `null` dulu sebelum mengakses array.
2. **Minor.** Nama file export R7 memakai periode bawaan (`receivables-aging_2026-12-01_2026-12-09.xlsx`) padahal R7 tidak memakai periode dan tanggal acuannya 31/12/2026. Menyesatkan. Saran: untuk R7 pakai `as_of` di nama file. Kolom "Dibayar" juga kosong, bukan 0, untuk invoice yang belum dibayar (kosmetik).

# Re-QA Fase 10 (sempit)

Yono, worktree `aryana-o2c-lara-fase10h`, branch `phase-10-followups`, HEAD `90287b4`. **0 blocker / 0 major / 0 minor.** Dua minor ditutup.

| Pemeriksaan | Hasil |
|---|---|
| Test follow-up | `ReportFollowupsTest.php` dengan DB `acm_o2c_test_yono`: 6 test lulus, 29 assertion. Full suite tidak dijalankan. |
| (1) Deprecation null offset | PASS. Test memakai `withoutDeprecationHandling()` dan membuka semua laporan tanpa filter, di layar dan xlsx. |
| (2) Nama file R7 | PASS. Test: `receivables-aging_2026-05-17.xlsx`. Manual: `receivables-aging_2026-12-31.xlsx`. Laporan periode tetap `{key}_{from}_{to}`. |
| (3) Dibayar = 0 | PASS. Test membaca xlsx: invoice unpaid `0` (int), partial `100000`; layar menampilkan `Rp 0`. Manual: sel Dibayar `0` numerik. |
| Efek samping `WithStrictNullComparison` | PASS. Manual R7 dan R8: bucket kosong dan kolom total kini `0` numerik. Nilai `null` (referensi, hari lewat tempo invoice belum jatuh tempo) tetap sel kosong. Satu test lintas laporan (R1) mengunci nol numerik. |

Manual satu percobaan di `acm_o2c_qa_yono`, sudah di-DROP.
