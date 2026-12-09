# Kontrak Fase 3 — Quotation

Ditetapkan oleh Narto (PM sekaligus lead architect), 2026-12-09.

**Acuan:**
- PRD §3.1, §3.2, §4 Tahap 1;
- keputusan #1, #3, #4, #8, dan #9 di `docs/prd-review.md`;
- skill `o2c-transaction-document` (pola wajib). Kontrak ini hanya mencatat detail atau pengecualian dari skill tersebut.

**Developer:** Sunyotok, full-stack (migration sampai UI dan test). Domain: `app/Domains/Quotation`.

## Tabel

Tabel `quotations` memakai kolom header standar dari skill (number, document_date, status, customer_id, customer_snapshot, kolom total, discount, rate pajak, notes, `*_by`/`*_at`, void_reason), ditambah:

| Kolom | Tipe | Keterangan |
|---|---|---|
| `valid_until` | date | Wajib dan ≥ `document_date`. Default di form: `document_date` + 30 hari. |
| `payment_term_days` | unsignedSmallInteger, nullable | Jumlah hari jatuh tempo. Diturunkan ke PO dan Invoice di fase berikutnya. |
| `payment_terms_note` | text, nullable | Keterangan termin bebas, misalnya "DP 30%, pelunasan setelah barang diterima". |
| `apply_vat` | bool | |
| `apply_income_tax23` | bool | |
| `approved_at`, `approved_by` | nullable | Waktu dan user yang **mencatat** persetujuan klien. |
| `rejected_at`, `rejected_by` | nullable | |
| `rejection_reason` | text, nullable | |

Tabel `quotation_items`:

| Kolom | Tipe | Keterangan |
|---|---|---|
| `quotation_id` | FK, cascade | |
| `product_id` | FK, restrict | |
| `product_code`, `product_name` | snapshot | |
| `quantity` | unsignedInteger ≥ 1 | |
| `unit_price` | unsignedBigInteger | Default dari `standard_price` produk dan boleh diubah. |
| `line_subtotal` | | |
| `notes` | nullable | |
| `position` | | Urutan baris. |

Satu produk boleh muncul lebih dari sekali dalam satu quotation, misalnya untuk varian custom yang dibedakan lewat `notes`.

## Status

Enum `QuotationStatus`, case-nya: `Draft`, `Sent`, `Approved`, `Rejected`, `Expired`, `Voided`.

| Dari | Ke | Action | Permission |
|---|---|---|---|
| Draft | (edit) | `UpdateQuotationDraft` | `quotation.update` |
| Draft | (dihapus permanen) | `DeleteQuotationDraft` | `quotation.delete` |
| Draft | Sent | `SendQuotation` (= issue: nomor `QT`, snapshot, tarif) | `quotation.update` |
| Sent | Approved | `ApproveQuotation` (mencatat persetujuan klien; dispatch `QuotationApproved`) | `quotation.approve` |
| Sent | Rejected | `RejectQuotation` (alasan opsional) | `quotation.approve` |
| Sent | Expired | `ExpireQuotations` (otomatis, lihat di bawah) | sistem |
| Sent, Approved | Voided | `VoidQuotation` (alasan wajib) | `quotation.approve` |

- Penolakan transisi yang tidak sah memakai `InvalidStatusTransition`.
- Draft **tidak** punya nomor. Penghapusan draft adalah satu-satunya hard delete di dokumen transaksi.
- **Expire otomatis:** command `quotations:expire` mengubah semua quotation `Sent` dengan `valid_until < hari ini` menjadi `Expired`. Command ini dijadwalkan harian lewat `routes/console.php` (Hostinger memakai cron `schedule:run`). Selain itu, `ApproveQuotation` menolak quotation yang sudah lewat `valid_until` walaupun command belum sempat jalan.
- **`DuplicateQuotation`:** membuat draft baru dari quotation dengan status apa pun. Harga dan produk diambil ulang dari master (bukan dari snapshot). Permission: `quotation.create`.
- Void untuk quotation Approved yang **sudah dikonversi ke PO** akan diblokir di Fase 4, karena tabel PO belum ada di Fase 3. Di Fase 3 void Approved tetap diizinkan.
- Event `QuotationApproved` (`ShouldDispatchAfterCommit`) sudah di-dispatch, tetapi belum punya listener. Listener-nya dibuat di Fase 4.

## Aturan data

- Klien dan produk di baris **baru** hanya boleh yang aktif.
- **Send ditolak** kalau klien nonaktif atau ada produk nonaktif, dengan error validasi per baris.
- Diskon, PPN, dan PPh 23 memakai `DocumentCalculator`. Tarif diambil lewat `FindEffectiveTaxRate` pada `document_date`:
  - saat draft disimpan, tarif ini hanya dipakai untuk preview;
  - saat Send, tarif diambil ulang dan di-snapshot.
- Kalau tarif tidak ditemukan (`TaxRateNotFound`), tampilkan sebagai error validasi, bukan error 500.
- Total selalu dihitung ulang di server.

## UI

Views di `resources/views/quotation/**`. Teks terjemahan di `app/Domains/Quotation/lang/id.json`. Kata umum memakai key yang sudah ada di root `lang/id.json`.

- **Index:**
  - filter status, rentang tanggal, klien, dan pencarian nomor;
  - badge status;
  - pagination 15.
- **Form draft:**
  - pilih klien;
  - tanggal dokumen dan `valid_until`;
  - termin;
  - baris item dinamis (vanilla JS): memilih produk mengisi harga default dari data attribute;
  - checkbox Diskon (nominal atau persen), PPN, dan PPh 23;
  - ringkasan total ditampilkan di halaman detail, dan hasil server yang berlaku.
- **Detail:**
  - header, item, dan total (subtotal, diskon, DPP, PPN, total, PPh 23, jumlah tagihan);
  - status beserta riwayat;
  - tombol aksi hanya muncul kalau transisinya sah **dan** user punya permission: Kirim, Tandai Disetujui, Tandai Ditolak, Void (modal dengan alasan), Duplikat, Hapus draft.
- **Sidebar:** Handoko sedang istirahat, jadi Sunyotok boleh mengubah `resources/views/components/ui/sidebar-menu.blade.php` khusus untuk memindahkan "Quotations" dari daftar modul mendatang menjadi link `route('quotations.index')`. Test sidebar disesuaikan.

## Di luar cakupan Fase 3

- Konversi ke PO (Fase 4).
- Cetak (Fase 8).
- Laporan (Fase 10).

## Keputusan tambahan (2026-12-09)

- **Timezone aplikasi `Asia/Jakarta`:** `config/app.php` memakai `env('APP_TIMEZONE', 'Asia/Jakarta')`, dan `.env.example` berisi `APP_TIMEZONE=Asia/Jakarta`. "Hari ini" untuk expire, penolakan approve, default tanggal dokumen, dan jadwal harian mengikuti WIB. Command `quotations:expire` dijadwalkan pukul 00:05 WIB.
- **Send ditolak** kalau `valid_until` sudah lewat dari hari ini (error validasi di `valid_until`), supaya nomor QT tidak terpakai untuk quotation yang langsung Expired.
- **Diskon nominal wajib rupiah utuh** (integer ≥ 0). Input berpecahan seperti `1.50` ditolak di validasi. Diskon persen boleh dua angka desimal (0–100). Aturan ini berlaku untuk semua dokumen transaksi.
- Semua checkbox (`apply_discount`, `apply_vat`, `apply_income_tax23`) wajib divalidasi `boolean` **sebelum** dinormalisasi. Nilai array atau nilai aneh lainnya ditolak dengan 422.
