# Audit struktur domain

Tujuan: menemukan kode yang melanggar konvensi `app/Domains`, lalu melaporkan dengan usulan perbaikan. **Laporkan dulu, jangan langsung memindahkan file** kecuali user minta.

## Checklist & perintah cepat

Jalankan dari root project.

1. **File di luar domain** (selain pengecualian yang diizinkan):
   ```bash
   find app -name '*.php' -not -path 'app/Domains/*' \
     -not -path 'app/Models/User.php' \
     -not -path 'app/Http/Controllers/Controller.php' \
     -not -path 'app/Providers/AppServiceProvider.php'
   ```
2. **Domain memakai `Http/` domain lain**:
   ```bash
   for d in app/Domains/*/; do n=$(basename "$d"); grep -rn "use App\\\\Domains\\\\[A-Za-z]*\\\\Http\\\\" "$d" | grep -v "Domains\\\\$n\\\\Http"; done
   ```
3. **Action domain lain dipanggil langsung untuk efek samping** (kandidat jadi Event/Listener): cari `use App\Domains\{Lain}\Actions\` di Actions/Listeners domain lain, lalu nilai: apakah ini query/bacaan (OK) atau efek samping/penulisan ke domain lain (sebaiknya event).
4. **Controller gemuk**: method controller yang memanggil `DB::`, `::create(`, `->save()`, `->update(` langsung, atau lebih dari ~15 baris → logika sebaiknya pindah ke Action.
   ```bash
   grep -rnE "DB::|::create\(|->save\(|->update\(" app/Domains/*/Http/Controllers
   ```
5. **Model tanpa `#[UseFactory]`** padahal punya `HasFactory`; factory tanpa `#[UseModel]`.
6. **Route domain di luar `routes.php` domain**: cek `routes/web.php` dan `routes/api.php` (kalau ada) untuk controller `App\Domains\...`.
7. **Provider domain tidak terdaftar**: setiap `app/Domains/*/*ServiceProvider.php` harus ada di `bootstrap/providers.php`.
8. **`Shared/` dipakai satu domain saja**: untuk tiap class di `Shared`, hitung domain yang meng-import-nya; kalau cuma satu, usulkan pindah.
9. **Test di lokasi salah**: test untuk domain `X` sebaiknya di `tests/Feature/X/` atau `tests/Unit/X/`.
10. **Logika atau query di Blade**: `grep -rnE "::(where|query|find|all)\(|->(where|count|sum)\(" resources/views` → pindahkan ke controller/model.
11. **View di luar folder domain-nya**: view untuk domain `X` sebaiknya di `resources/views/x/`.
12. **Folder kosong / generik** (`Helpers/`, `Utils/`, `Services/` serba-guna) di dalam domain.

## Format laporan

```
## Audit struktur domain

### ❌ Pelanggaran
- [kategori] path/file.php:baris — masalah singkat → usulan

### ⚠️ Perlu dicek
- ...

### ✅ Sudah sesuai
- ringkas: domain yang bersih
```

Urutkan dari yang paling berdampak (batas domain bocor > logika di controller > penempatan file).
