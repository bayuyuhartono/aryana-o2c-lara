Verdict: PASS

# QA ulang Fase 6 — Invoice

Wardoyo (t11). **0 blocker / 0 major / 0 minor.** Temuan cakupan di `fase-6-hasil-1.md` ditutup.

| Pemeriksaan | Hasil |
|---|---|
| V2 | PASS. Assertion memuat ulang SJ1–SJ3 dan memastikan ketiganya `Invoiced`. |
| V11 | PASS. Setelah void invoice, revisi harga, diskon menjadi Rp5.000, dan flag PPN berhasil. Void SJ juga berhasil. |
| V14 dan badge | PASS. HTTP memeriksa atribut khusus badge sebelum/sesudah jatuh tempo, mengecualikan Voided, dan memeriksa filter. View detail dan index memakai label terjemahan “Lewat jatuh tempo”. |
| A1 | PASS. Finance berhasil edit melalui PUT dan test memeriksa alamat serta subtotal tersimpan. DELETE draft diverifikasi lewat ketiadaan record. |
| Agregat invoice di PO | PASS. Kedua kolom unsigned bigint default 0. Issue/void mengirim jumlah absolut invoice aktif ke listener PO. Test memeriksa perubahan dan reset agregat ke nol. |
| Koreksi clamp | PASS. `ensureDiscountRange` memeriksa batas bawah dan atas setelah hitung ulang dalam transaksi revisi. Test memakai diskon Rp10.000.000 dan harga B turun ke Rp1, mengunci error `discount_value` serta revisi tetap 0. Harga B Rp300.000 diterima. |

`DB_DATABASE=acm_o2c_test_wardoyo php artisan test --parallel --compact` exit 0, 752 test lulus, 3.150 assertion. `vendor/bin/pint --test` exit 0, passed. Verifikasi terbatas pada kode dan test sesuai arahan.
