Verdict: PASS

# QA Kop Surat Dummy

Yono, branch `letterhead-dummy`, HEAD `4804b46`. **0 blocker / 0 major / 1 minor.**

`DB_DATABASE=acm_o2c_test_yono php artisan test tests/Feature/Invoice/InvoicePrintTest.php` → 26 test lulus, 125 assertion. Full suite tidak dijalankan.

| Pemeriksaan | Hasil |
|---|---|
| (1) Data dummy | PASS. `.env.example` baris 72: "Dummy company data: replace with the client's real data (and the logo) before go-live", diulang di blok produksi (baris 89–90). `config/company.php` menyebut default sebagai DUMMY. `deploy-hostinger.md` B.3 memuat semua `COMPANY_*` sebagai placeholder klien dan menulis tebal bahwa data dan logo **wajib diganti sebelum go-live**, termasuk risiko kop berisi data fiktif dan cara mengganti logo. Test mengunci isi `.env.example` dan file logo. |
| (2) `CompanyProfile` | PASS. Path relatif dihitung dari `base_path()`, absolut (`/…` atau `C:\…`) dipakai apa adanya, kosong atau file tidak ada → string kosong tanpa error. Test: relatif, absolut, dan tiga kasus tidak ada (relatif, absolut, kosong). A4 hanya merender `<img>` kalau path tidak kosong dan `is_file`. |
| (3) Logo hanya A4 | PASS. `<img>` hanya ada di `print/a4-layout`; `dot-matrix-layout` tidak menyebut logo. Test: A4 memuat `<img src=…company-logo.png>`, dot matrix invoice tidak memuat `<img` atau `company-logo`. Test hanya mencakup invoice; SJ dan kwitansi aman karena layout dibagi. |
| (4) Nomor tidak terputus | PASS. `.nowrap { white-space: nowrap }` ada di layout A4. Class dipakai pada nomor di SJ (nomor, PO, PO klien), invoice (nomor, PO, PO klien, tiap nomor SJ) dan kwitansi (nomor KW). Test invoice meng-assert class tersebut dan bahwa nama klien panjang tidak ikut `nowrap`. SJ dan kwitansi diverifikasi lewat kode saja (tanpa test khusus). |

## Temuan

1. **Minor.** Tidak ada penjaga otomatis. Kalau `COMPANY_*` lupa diisi di `.env` produksi, `config/company.php` diam-diam memakai nilai dummy, dan `app:preflight` tetap lulus. Satu-satunya pengaman adalah teks panduan. Saran: cek preflight bahwa `COMPANY_NAME` tidak sama dengan nilai dummy di produksi (atau minimal peringatan).
