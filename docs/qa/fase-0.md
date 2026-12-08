# Brief QA — Fase 0 Fondasi

Untuk: Wardoyo (QA). Dari: Narto (PM).

Acuan: `docs/prd.md`, `docs/prd-review.md` (kolom Keputusan mengikat), `docs/plan.md` Fase 0, dan aturan skill di `.claude/skills/` (`domain-modular`, `daisyui-blade`, `laravel-best-practices`, `testing-best-practices`).

**Jangan mengubah kode.** Tugas QA hanya memeriksa dan melaporkan.

## Yang dijalankan

```
php artisan migrate:fresh --seed
php artisan test --compact
vendor/bin/pint --test
npm run build
```

## Checklist

### Penomoran dokumen
- [ ] Format `KODE-ACM/YYYY/MM/XXX` untuk QT, PO, SJ, INV, KW.
- [ ] Reset bulanan mengikuti tanggal dokumen, bukan tanggal hari ini.
- [ ] Counter memakai `lockForUpdate` di dalam transaksi.
- [ ] Nomor tidak dipakai ulang.

### Kalkulator
- [ ] Tidak memakai float untuk uang.
- [ ] Diskon nominal dan persen benar.
- [ ] PPN ditambahkan, PPh 23 dipotong.
- [ ] Prorata diskon berdasarkan nilai, dan total semua invoice sama persis dengan total PO (cek kasus pembulatan).

### Tarif pajak
- [ ] Ada tanggal berlaku.
- [ ] Seed PPN 11% dan PPh 23 2%.
- [ ] Lookup sesuai tanggal benar.

### Audit log dan seeder
- [ ] Activitylog v5 terkonfigurasi.
- [ ] Super Admin bisa login.
- [ ] Password seeder tidak di-hardcode tanpa env.

### Login
- [ ] Login sukses dan gagal ditangani dengan benar.
- [ ] Ada rate limit.
- [ ] Session di-regenerate.
- [ ] Logout berjalan.
- [ ] Guest diarahkan ke halaman login.

### UI
- [ ] Tema daisyUI 5 `acm` sesuai palet PRD §5.5, termasuk hover primary #1D4ED8.
- [ ] Class daisyUI 5, bukan v4.
- [ ] Ada komponen bersama: tabel, form field + error, badge, modal.

### Struktur
- [ ] Kode PHP berada di `app/Domains/{Domain}` sesuai skill `domain-modular`.
- [ ] Tidak ada dependensi baru selain 4 package yang disetujui.

### Test
- [ ] Setiap aturan di atas punya test, dan test-nya menguji perilaku, bukan sekadar ada.

## Laporan

Tulis hasilnya ke `docs/qa/fase-0-hasil.md` dengan format:

```
Verdict: PASS | FAIL

| # | Severity (blocker/major/minor) | File:line | Temuan | Cara reproduksi |
```

Sertakan juga output ringkas dari setiap perintah di atas.

## Catatan keputusan PM (jangan dilaporkan sebagai bug)

- Semua nominal dibulatkan ke rupiah utuh dengan HalfUp.
- PPh 23 dihitung dari DPP setelah diskon, tanpa PPN. `grandTotal = DPP + PPN`, `amountDue = grandTotal − PPh 23`.
- Yang dijamin pas ke total PO hanya total diskon prorata. PPN dan PPh 23 dihitung per invoice, jadi boleh selisih ±Rp1.
- Di SQLite `lockForUpdate` tidak berpengaruh; uji race di MySQL masuk Fase 11. Cukup cek bahwa lock dan unique index ada di kode.
- Route domain berada di `app/Domains/*/routes.php`, bukan di `routes/web.php`, sesuai skill `domain-modular`.
- Kredensial lokal Super Admin: `superadmin@acm.local` / `Acm-O2c#Lokal2026!`.
- Warna palet dan hover tema **tidak** wajib punya test otomatis; cukup diperiksa lewat inspeksi CSS. Ini berlaku untuk semua fase.
