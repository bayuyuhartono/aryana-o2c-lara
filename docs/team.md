# Tim ACM O2C

Ditetapkan oleh Narto, 2026-12-09.

## Peran

| Nama | Tab herdr | Agent | Peran |
|---|---|---|---|
| **Narto** | t12 | Claude | PM sekaligus lead architect. Memutuskan scope dan keputusan produk, arsitektur, kontrak antar developer, dan nama class/API. Me-review kode sebelum QA dan menjadi penengah kalau ada perbedaan pendapat teknis. Satu-satunya yang melakukan commit. |
| **Sunyotok** | t13 | Claude | Developer, condong ke backend: domain logic, model, migration, action, event, dan seeder. |
| **Handoko** | t10 | Claude | Developer, condong ke web: controller, request, policy, middleware, Blade, UI, dan route. |
| **Wardoyo** | t11 | Codex | QA. Memeriksa hasil tiap fase terhadap PRD, keputusan, kontrak, dan skill. Tidak mengubah kode. |

Pembagian backend/web hanya titik awal. Pembagian sebenarnya ditetapkan Narto per fase berdasarkan kepemilikan file.

## Alur per fase

1. Narto menulis desain dan kontrak fase di `docs/qa/fase-N-kontrak.md` (kalau perlu), lalu membagi tugas.
2. Developer membaca kontrak, memuat skill yang relevan, mengerjakan tugas plus test, menjalankan test dan Pint, lalu melapor ke Narto.
3. Narto me-review kode. Masalah desain dikembalikan ke developer.
4. Narto mengirim brief ke Wardoyo (`docs/qa/fase-N.md`). Wardoyo menulis hasilnya ke `docs/qa/fase-N-hasil.md`.
5. Kalau hasilnya FAIL, Narto meneruskan temuan ke developer pemilik file, lalu QA mengecek ulang. Kalau PASS, Narto melakukan commit dan memperbarui `docs/plan.md`.

## Standar bahasa di kode (keputusan user, 2026-12-09, wajib)

- **Semua kode berbahasa Inggris:** nama variabel, method, class, kolom DB, route, key array, komentar, PHPDoc, nama/deskripsi test (`test('...')`, `it('...')`), pesan exception, deskripsi audit log, dan pesan commit.
- **Teks yang dilihat user tetap berbahasa Indonesia**, tetapi tidak boleh ditulis langsung di PHP atau Blade. Pakai `__('English source text')` dengan terjemahan di `lang/id.json`. File `lang/id/validation.php`, `auth.php`, `pagination.php`, dan `passwords.php` diterjemahkan manual, tanpa package tambahan. `APP_LOCALE=id`.
- **Lokasi terjemahan:**
  - Teks milik domain disimpan di `app/Domains/{Domain}/lang/id.json`, dimuat oleh ServiceProvider domain itu lewat `$this->loadJsonTranslationsFrom(__DIR__.'/lang')`. Domain yang memiliki file itu yang memeliharanya.
  - Teks umum (layout, komponen `ui.*`, login, pagination, validasi) disimpan di `lang/id.json` dan `lang/id/*.php` di root.
- **Terjemahan JSON Laravel berada dalam satu namespace global.** Kata umum yang dipakai lintas domain (Search, Save, Edit, Back, Status, Active, Actions, dan sejenisnya) hanya boleh ada di `lang/id.json` root. File domain hanya berisi frasa khusus domain itu. Jangan mendefinisikan key yang sama di dua file.
- `label()` di enum mengembalikan `__('English label')`.
- Pesan exception domain yang ditampilkan ke user ditulis dalam bahasa Inggris di kode, lalu diterjemahkan lewat `__()` saat ditampilkan.
- Satu-satunya pengecualian: data atau istilah dokumen resmi yang memang berupa format, misalnya kode `SJ` dan `KW` serta format `Rp 1.234.567`.

- **Terjemahan komentar dan PHPDoc** ke bahasa Inggris dikerjakan oleh agent Codex terpisah. Developer tidak perlu menerjemahkan komentar lama, dan QA tidak memeriksa bahasa komentar. Komentar baru tetap ditulis dalam bahasa Inggris.

## Aturan

- **Sumber kebenaran:** `docs/prd.md`, kolom Keputusan di `docs/prd-review.md`, `docs/plan.md`, kontrak fase, dan skill di `.claude/skills/`. Kalau ada yang bertentangan, keputusan Narto yang terbaru berlaku.
- **Jangan menebak.** Kalau ada keputusan produk atau desain yang belum jelas, tanya Narto dulu. Sambil menunggu, kerjakan bagian yang tidak bergantung pada keputusan itu.
- **Hanya ubah file milik sendiri** sesuai pembagian fase. Kalau butuh perubahan di file orang lain, lewat Narto.
- **Jangan menimpa file utuh-utuh** kalau file itu mungkin dibuat orang lain. Baca dulu isinya, lalu tambahkan. Setiap file `lang/id.json` hanya punya satu pemilik; khusus `app/Domains/Access/lang/id.json`, pemiliknya Handoko.
- **Developer dan QA tidak melakukan commit**, tidak menambah dependensi, dan tidak mengubah `docs/`, kecuali file laporan QA.
- **Laporan** berisi: file yang diubah, hasil test, penyimpangan dari tugas beserta alasannya, dan hal yang perlu diputuskan.
- **Kanal komunikasi:**
  - Developer → Narto: SendMessage ke sesi `Narto`.
  - Narto → Wardoyo: `hc send t11`.
  - Wardoyo → Narto: `hc send t12 '<ringkasan>'`.
