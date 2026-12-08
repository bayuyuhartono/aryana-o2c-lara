---
name: daisyui-blade
description: Konvensi UI project O2C ini — Blade + Tailwind CSS v4 + daisyUI 5. Pakai skill ini setiap kali membuat atau mengubah file Blade (resources/views/**), halaman index/create/edit/show, form, tabel, modal, alert/flash, badge status, layout, navbar/sidebar, atau komponen Blade — dan saat user bilang "bikin halaman", "tampilan", "UI", "styling", "daisy", atau "rapikan tampilan", walaupun daisyUI tidak disebut. Berisi class daisyUI 5 yang benar (bukan v4), pola komponen Blade bersama, dan cara menampilkan error validasi Laravel.
---

# UI: Blade + daisyUI 5

Semua tampilan di project ini memakai **daisyUI 5 di atas Tailwind CSS v4**. daisyUI memberi class komponen (`btn`, `card`, `table`, `input`, …) dan tema; Tailwind dipakai untuk layout dan spacing (`flex`, `grid`, `gap-4`, `p-6`). Alasannya: markup konsisten antar halaman, dan ganti tema/dark mode cukup dari satu tempat.

Lokasi view mengikuti skill `domain-modular`: `resources/views/{domain}/...`, komponen bersama di `resources/views/components/`.

## Setup (sekali saja)

`resources/css/app.css`:

```css
@import 'tailwindcss';
@plugin "daisyui" {
    themes: light --default, dark --prefersdark;
}
```

Paket: `npm i -D daisyui@latest`. Kalau `daisyui` belum ada di `package.json`, **minta izin user dulu** sebelum install (aturan project: dependensi tidak diubah tanpa persetujuan).

## Aturan

1. **Pakai komponen daisyUI dulu, baru utility Tailwind.** Tombol = `btn btn-primary`, bukan `px-4 py-2 bg-blue-600 rounded`. Utility Tailwind untuk layout, jarak, ukuran, dan tipografi.
2. **Warna semantik saja**: `primary`, `secondary`, `accent`, `neutral`, `info`, `success`, `warning`, `error`, `base-100/200/300`, `base-content`. Jangan `bg-blue-500` / `text-gray-700` — warna mentah tidak ikut tema dan rusak di dark mode.
3. **Tulis nama class lengkap di source.** Tailwind hanya menghasilkan class yang terlihat utuh di file. `badge-{{ $color }}` **tidak akan jalan**. Pakai `@class([...])`, `match`, atau method yang mengembalikan string class lengkap (mis. `'badge-success'`).
4. **Class daisyUI 5, bukan v4.** Banyak contoh di internet masih v4. Yang sudah dihapus:

   | v4 (jangan dipakai) | v5 |
   |---|---|
   | `form-control`, `label-text`, `label-text-alt` | `fieldset`, `fieldset-legend`, `label` |
   | `input-bordered`, `select-bordered`, `textarea-bordered` | tidak perlu — border sudah default (`*-ghost` untuk tanpa border) |
   | `btn-group`, `input-group` | `join` + `join-item` |
   | `card-bordered`, `card-compact` | `card-border`, `card-sm` |
   | `tabs-bordered`, `tabs-lifted`, `tabs-boxed` | `tabs-border`, `tabs-lift`, `tabs-box` |
   | `btm-nav` | `dock` |
   | `hover` pada `<tr>` | `hover:bg-base-300` |
   | menu `active` / `disabled` | `menu-active` / `menu-disabled` |

   `input` dan `select` di v5 default lebar 20rem — tambah `w-full` kalau perlu penuh.
5. **Error validasi Laravel**: field yang error diberi `input-error` / `select-error` / `textarea-error`, pesan di `<p class="label text-error">`. Selalu isi ulang dengan `old()`.
6. **Interaksi tanpa JS tambahan dulu**: modal pakai `<dialog class="modal">` + `showModal()`, dropdown pakai `dropdown` / `<details>`. Jangan tambah library JS tanpa izin.
7. **Ulang ≥3 kali → jadikan komponen Blade** di `resources/views/components/ui/`. Sebelum bikin komponen baru, cek yang sudah ada (`ls resources/views/components -R`).
8. **Aksesibilitas dasar**: `<label for>` ↔ `id`, `role="alert"` di alert, `aria-label` untuk tombol yang cuma ikon.

## Komponen bersama standar

Kalau belum ada, buat ini lebih dulu (template di [references/components.md](references/components.md)):

| Komponen | Pemakaian |
|---|---|
| `layouts/app.blade.php` | `<x-layouts.app title="Orders">…</x-layouts.app>` — navbar, sidebar (drawer), flash message, `@vite` |
| `ui/flash.blade.php` | alert dari `session('success')` / `session('error')`, sudah dipanggil di layout |
| `ui/field.blade.php` | `<x-ui.field name="number" label="Nomor" />` — fieldset + input + error |
| `ui/page-header.blade.php` | judul halaman + slot tombol aksi |
| `ui/confirm-delete.blade.php` | modal konfirmasi hapus dengan form `DELETE` |

## Pola halaman

Contoh lengkap halaman index (tabel + pagination + empty state), form create/edit, show, dan badge status ada di [references/patterns.md](references/patterns.md). Baca file itu saat membuat halaman CRUD baru.

Ringkas:
- **Index**: `x-ui.page-header` → `card` berisi `table table-zebra` di dalam `overflow-x-auto` → `{{ $items->links() }}`. Kalau kosong, tampilkan empty state, jangan tabel kosong.
- **Form**: satu partial `_form.blade.php` dipakai create dan edit; tombol `btn btn-primary` untuk submit, `btn btn-ghost` untuk batal.
- **Status enum**: enum punya method `label()` dan `badgeClass()` yang mengembalikan class lengkap → `<span class="badge badge-soft {{ $order->status->badgeClass() }}">`.

## Cek sebelum selesai

- `npm run build` (atau minta user jalankan `npm run dev`) kalau class baru tidak muncul.
- Buka halaman di light dan dark mode kalau mengubah warna.
- Untuk utility Tailwind umum (responsive, grid, spacing) lihat juga skill `tailwindcss-development`.
