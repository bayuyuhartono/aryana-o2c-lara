## Pengantar

ACM O2C (Order to Cash) adalah aplikasi PT Aryana Catur Mandiri untuk mengurus pesanan klien dari penawaran harga sampai uang diterima. Setiap dokumen dibuat dari dokumen sebelumnya, sehingga data klien, barang, harga, dan pajak tidak perlu diketik ulang.

Urutan dokumennya:

1. **Quotation (penawaran harga)**: dibuat Sales dan dikirim ke klien.
2. **Purchase Order (PO)**: pesanan klien. Bisa dibuat dari quotation yang disetujui, atau langsung tanpa quotation.
3. **Surat Jalan (SJ)**: dokumen pengiriman barang dari PO. Satu PO boleh dikirim bertahap dengan beberapa surat jalan.
4. **Invoice (tagihan)**: dibuat Finance dari surat jalan yang sudah terbit, untuk menagih barang yang sudah dikirim.
5. **Pembayaran dan kwitansi**: pembayaran dari klien dicatat, diverifikasi, lalu kwitansinya bisa dicetak.

[[alur-dokumen]]

Aplikasi menjaga urutan ini. Contohnya, surat jalan hanya bisa dibuat dari PO yang sudah diterbitkan. Jumlah barang yang dikirim juga tidak bisa melebihi sisa pesanan.

## Masuk dan hak akses

Akun dibuat oleh Super Admin. Pengguna tidak bisa mendaftar sendiri.

1. Buka alamat aplikasi di browser.
2. Isi **Email** dan **Password**. Ikon mata di kolom password menampilkan atau menyembunyikan isinya.
3. Centang **Ingat saya** kalau komputer itu dipakai sendiri.
4. Klik **Masuk**.

Kalau email atau password salah, muncul pesan merah di atas form. Setelah beberapa kali salah berturut-turut, login dikunci sementara; tunggu sebentar lalu coba lagi. Akun yang dinonaktifkan Super Admin tidak bisa masuk sama sekali. Untuk keluar, klik tombol keluar di kartu profil pada bagian bawah sidebar.

Setiap pengguna punya satu peran (role). Peran menentukan menu dan tombol yang muncul: tombol yang tidak boleh dipakai tidak ditampilkan sama sekali.

| Peran | Pekerjaan utama | Hak bawaan |
| --- | --- | --- |
| Super Admin / IT | Mengelola pengguna, peran, dan pengaturan | Semua hak, tidak bisa dibatasi |
| Sales / Admin Penjualan | Quotation dan PO | Penuh untuk quotation dan PO; membuat dan mengubah klien; melihat produk, surat jalan, invoice, pembayaran, laporan |
| Produksi / PPIC & Gudang | Produk, material, BOM, pengiriman | Penuh untuk surat jalan; produk dan material (buat, ubah, hapus); mengubah PO; sinkronisasi BOM ke master data |
| Finance / Accounting | Tagihan dan pembayaran | Penuh untuk invoice dan pembayaran; mengubah pengaturan; mencetak laporan |
| Manajemen / Direktur | Memantau | Melihat semua modul; mencetak laporan |

Hak bawaan di atas bisa diubah Super Admin per peran, atau per pengguna lewat override (lihat bagian Administrasi).

## Tampilan dan navigasi

Semua menu ada di sidebar kiri. Menu yang tidak sesuai hak akses Anda tidak ditampilkan.

| Kelompok | Menu |
| --- | --- |
| (atas) | Dashboard |
| Transaksi | Quotation, Purchase Order, Surat Jalan, Invoice, Pembayaran |
| Laporan | Laporan |
| Master Data | Klien, Material, Produk |
| Pengaturan | Pengguna, Role & hak akses |
| Bantuan | Panduan Pengguna (halaman ini) |

- **Ciutkan menu**: tombol panah di sidebar mengecilkan sidebar menjadi ikon saja. Pilihan ini diingat browser.
- **Di HP atau tablet**: sidebar disembunyikan. Ketuk ikon menu (tiga garis) di kiri atas untuk membukanya.
- **Angka di menu Pembayaran**: jumlah pembayaran yang menunggu verifikasi. Hanya muncul untuk pengguna yang boleh memverifikasi pembayaran.
- **Kartu profil** di bawah sidebar menampilkan nama dan peran Anda, beserta tombol **Keluar**.

### Dashboard

Dashboard merangkum kegiatan dalam satu periode: jumlah quotation terkirim, PO terbit, surat jalan terbit, invoice terbit, PO aktif, progres pengiriman, tagihan belum lunas (termasuk yang lewat jatuh tempo), dan pendapatan lunas. Isi tanggal **Dari** dan **Sampai** lalu klik **Terapkan**. Centang **Bandingkan dengan tahun lalu (YoY)** untuk melihat angka periode yang sama tahun lalu.

### Daftar dan pencarian

Setiap menu membuka halaman daftar. Di atas tabel ada baris filter. Daftar dokumen transaksi punya kotak **Cari** (nomor), pilihan status, dan rentang tanggal; daftar data master punya kotak **Cari** (kode atau nama) dan pilihan Aktif/Nonaktif. Klik **Cari** untuk menerapkan dan **Reset** untuk menghapus filter. Klik nomor dokumen atau tombol **Lihat** untuk membuka detailnya.

### Halaman detail

Halaman detail menampilkan isi dokumen, statusnya, tombol aksi yang boleh Anda pakai, dan bagian **Riwayat** yang mencatat siapa melakukan apa dan kapan. Aksi penting seperti Kirim, Terbitkan, dan Void selalu meminta konfirmasi dulu.

## Data master

Data master (klien, material, produk) harus diisi sebelum membuat dokumen transaksi. Kode diketik sendiri, harus unik, dan otomatis diubah ke huruf besar.

### Klien

Menu **Master Data > Klien**, lalu klik **+ Klien baru**. Isi kode, nama perusahaan, NPWP (opsional, 15 atau 16 digit), data PIC (nama, telepon, email), dan alamat kirim. Centang **Alamat tagih sama dengan alamat kirim** kalau alamatnya sama; kalau tidak, isi alamat tagih sendiri.

### Material

Menu **Master Data > Material**, lalu klik **+ Material baru**. Isi kode, nama, satuan (Kg, Batang, Pcs, Meter, Lembar, Liter, Set, Roll), stok, dan harga awal.

- **Stok** hanya informasi dan tidak berkurang otomatis saat barang dikirim.
- **Harga** diubah dari halaman detail material lewat tombol **Ubah harga**. Setiap perubahan tercatat di **Riwayat harga** beserta sumbernya: Harga awal, Ubah manual, atau Sinkronisasi dari PO.

### Produk dan BOM

Menu **Master Data > Produk**, lalu klik **+ Produk baru**. Isi kode, nama produk, spesifikasi, dan harga jual standar.

Bagian **Bill of Materials per 1 unit** berisi material yang dibutuhkan untuk membuat satu unit produk. Klik **+ Tambah material**, pilih material, lalu isi takarannya (maksimal 4 angka desimal). Satu material hanya boleh muncul sekali dalam satu BOM. **Estimasi HPP per unit** dihitung otomatis dari takaran dikali harga terkini material.

### Hapus atau nonaktifkan

Data yang belum pernah dipakai di dokumen bisa dihapus. Data yang sudah dipakai tidak bisa dihapus dan muncul pesan "Data masih dipakai di dokumen lain, nonaktifkan saja". Data yang dinonaktifkan tidak muncul lagi di pilihan dokumen baru, tetapi dokumen lama tetap utuh. Data itu bisa diaktifkan kembali kapan saja.

## Quotation

Quotation dibuat sebagai draft, dikirim ke klien, lalu dicatat hasilnya: disetujui, ditolak, atau kedaluwarsa. Nomor quotation berformat QT-ACM/tahun/bulan/urutan, misalnya QT-ACM/2026/12/001.

### Membuat quotation

1. Buka **Transaksi > Quotation**, klik **+ Quotation baru**.
2. Pilih klien (hanya klien aktif), lalu isi PIC, tanggal dokumen, **Berlaku sampai**, termin pembayaran (hari), dan keterangan termin.
3. Klik **+ Tambah item**, pilih produk, isi jumlah (minimal 1). Harga satuan terisi otomatis dari harga jual standar produk dan boleh diubah.
4. Di bagian **Diskon dan pajak**, pilih jenis diskon (Nominal atau Persen) dan nilainya, lalu centang PPN dan/atau PPh 23 kalau berlaku.
5. Klik **Simpan**. Total dihitung saat draft disimpan.

Selama masih draft, quotation bisa diedit atau dihapus dengan **Hapus draft**.

### Mengirim

Klik **Kirim** di halaman detail. Quotation mendapat nomor dan tidak bisa diedit lagi. Kalau tanggal **Berlaku sampai** sudah lewat, perbarui dulu di draft sebelum mengirim.

### Mencatat jawaban klien

| Tombol | Kapan dipakai | Catatan |
| --- | --- | --- |
| Tandai Disetujui | Klien setuju | Hanya selama masa berlaku belum lewat |
| Tandai Ditolak | Klien menolak | Alasan penolakan boleh diisi |
| Void | Quotation dibatalkan | Alasan wajib diisi; bisa untuk quotation Terkirim atau Disetujui |

Quotation Terkirim yang lewat masa berlaku otomatis berubah menjadi **Kedaluwarsa** setiap hari pukul 00.05. Quotation kedaluwarsa tidak bisa disetujui; buat quotation baru dengan **Duplikat**.

### Status quotation

| Status | Arti |
| --- | --- |
| Draft | Masih disusun, bisa diedit |
| Terkirim | Sudah bernomor dan dikirim ke klien |
| Disetujui | Klien setuju; siap dijadikan PO |
| Sudah jadi PO | PO sudah dibuat dari quotation ini |
| Ditolak | Klien menolak |
| Kedaluwarsa | Masa berlaku lewat sebelum ada jawaban |
| Di-void | Dibatalkan |

Quotation **Sudah jadi PO** kembali menjadi **Disetujui** kalau draft PO-nya dihapus atau PO-nya di-void.

### Duplikat

Tombol **Duplikat** membuat draft baru dari quotation apa pun, termasuk yang ditolak atau kedaluwarsa. Draft baru bertanggal hari ini, berlaku 30 hari, dan memakai data serta harga produk terbaru dari master data.

## Purchase Order

PO adalah pesanan resmi klien dan menjadi dasar pengiriman serta penagihan. Nomornya berformat PO-ACM/tahun/bulan/urutan. Setelah direvisi, nomornya diberi akhiran -REV1, -REV2, dan seterusnya.

### Membuat PO dari quotation

1. Buka quotation berstatus **Disetujui**, lalu klik **Buat PO**.
2. Terbentuk draft PO yang menyalin klien, item, jumlah, harga, diskon, pajak, termin, dan catatan dari quotation. BOM tiap item diambil dari template produk.
3. Lengkapi draft, misalnya **Nomor PO klien**, lalu simpan.

Satu quotation hanya bisa punya satu PO aktif. Klien pada PO dari quotation tidak bisa diganti.

### Membuat PO langsung

Untuk pesanan tanpa quotation, buka **Transaksi > Purchase Order** dan klik **+ PO baru**. Isiannya sama dengan quotation, ditambah nomor PO klien.

### BOM, HPP, dan margin

Setiap item PO membawa BOM-nya sendiri, yaitu salinan dari template produk. Material, takaran, dan harganya boleh diubah khusus untuk PO ini tanpa mengubah master data. PO menampilkan biaya per unit, HPP material, dan **Margin sebelum pajak**.

Kalau perubahan BOM atau harga itu juga harus berlaku untuk pesanan berikutnya, centang **Simpan perubahan material & harga ke Master Data** pada item tersebut. Perubahan dikirim ke master data saat PO diterbitkan atau direvisi. Hanya pengguna dengan hak sinkronisasi (bawaannya PPIC) yang bisa menjalankannya. Kalau template BOM produk berubah sejak PO dibuat, klik **Muat ulang BOM dari template** atau hilangkan centangnya.

### Menerbitkan

Klik **Terbitkan**. PO mendapat nomor, dan sejak itu perubahan hanya bisa lewat revisi. Surat jalan dan invoice hanya bisa dibuat dari PO yang sudah terbit.

### Revisi

Klik **Revisi** pada PO terbit, ubah isinya, isi **Alasan revisi**, lalu klik **Simpan revisi**. Versi sebelumnya tetap tersimpan di **Riwayat revisi** dan hanya bisa dibaca. Batasan revisi:

- Klien, tanggal dokumen, dan nomor dasar PO tidak berubah.
- Jumlah item tidak boleh di bawah jumlah yang sudah dikirim.
- Item yang sudah dikirim atau ditagih tidak bisa dihapus, dan harga item yang sudah ditagih terkunci.
- Diskon dan pajak terkunci kalau PO sudah ditagih.

### Status PO

| Status | Arti |
| --- | --- |
| Draft | Masih disusun, bisa diedit atau dihapus |
| Terbit | Aktif; bisa dikirim dan ditagih |
| Ditutup | Semua barang terkirim, semua item tertagih, dan semua invoice lunas |
| Di-void | Dibatalkan |

PO berubah ke **Ditutup** secara otomatis, dan kembali ke **Terbit** kalau salah satu syarat itu tidak terpenuhi lagi, misalnya ada pembayaran yang di-void. Status pengiriman ditampilkan terpisah: **Belum dikirim**, **Terkirim sebagian**, atau **Terkirim penuh**. Di halaman detail, setiap item menampilkan jumlah terkirim, sisa, dan yang sudah ditagih.

### Void PO

PO hanya bisa di-void selama belum ada surat jalan atau invoice yang terbit, dan alasan wajib diisi. Kalau PO dibuat dari quotation, quotation itu kembali berstatus **Disetujui**.

## Surat Jalan

Surat jalan mencatat barang yang dikirim untuk satu PO. Satu PO boleh dikirim bertahap dengan beberapa surat jalan, selama totalnya tidak melebihi jumlah pesanan. Nomornya berformat SJ-ACM/tahun/bulan/urutan.

### Membuat surat jalan

1. Buka PO berstatus **Terbit**, lalu klik **Buat Surat Jalan**.
2. Isi tanggal, **Nama sopir**, **Nomor kendaraan**, dan **Nama penerima**.
3. Setiap item menampilkan jumlah **Dipesan** dan **Sisa**. Isi **Jumlah kirim** untuk item yang dikirim kali ini. Item dengan jumlah 0 tidak ikut; minimal satu item harus diisi.
4. Klik **Simpan**. Surat jalan tersimpan sebagai draft yang masih bisa diedit atau dihapus.
5. Klik **Terbitkan**. Surat jalan mendapat nomor dan jumlah terkirim di PO bertambah.

Jumlah kirim dicek ulang saat diterbitkan. Kalau surat jalan lain sudah lebih dulu terbit dan sisa pesanan tidak cukup, muncul pesan "Jumlah melebihi sisa".

### Status surat jalan

| Status | Arti |
| --- | --- |
| Draft | Belum dihitung sebagai barang terkirim; belum bisa dicetak |
| Terbit | Barang dihitung terkirim; bisa dicetak dan ditagih |
| Di-void | Dibatalkan; jumlahnya dikembalikan ke sisa PO |

Status tagihannya ditampilkan terpisah: **Belum ditagih** atau **Sudah ditagih**. Laporan "Surat Jalan Belum Ditagih" membantu Finance melihat pengiriman yang belum dibuatkan invoice.

### Void surat jalan

Klik **Void** dan isi alasannya. Surat jalan yang sudah ditagih tidak bisa di-void; void dulu invoice-nya.

Surat jalan dicetak tanpa harga. Cara mencetak dijelaskan di bagian Cetak dokumen.

## Invoice

Invoice menagih barang yang sudah dikirim. Isinya diambil dari surat jalan terbit: jumlah dari surat jalan, harga dari PO. Satu invoice boleh memuat beberapa surat jalan dari PO yang sama, dan setiap surat jalan ditagih utuh. Nomornya berformat INV-ACM/tahun/bulan/urutan.

### Membuat invoice

1. Buka PO berstatus **Terbit**, lalu klik **Buat Invoice**.
2. Di bagian **Surat Jalan yang ditagih**, centang surat jalan yang akan ditagih. Hanya surat jalan terbit yang belum ditagih yang muncul.
3. Isi tanggal invoice, lalu klik **Simpan**. Subtotal, diskon, dan pajak pada draft masih berupa perkiraan.
4. Klik **Terbitkan**. Invoice mendapat nomor, diskon dan pajak ditetapkan, dan surat jalan terpilih berubah menjadi **Sudah ditagih**.

### Diskon, pajak, dan jatuh tempo

- **Pajak** mengikuti PO: PPN dan PPh 23 dihitung dari DPP invoice ini dengan tarif yang tercatat di PO.
- **Diskon** PO dibagi ke invoice-invoice-nya. Invoice terakhir menyesuaikan sisanya, sehingga total diskon semua invoice sama dengan diskon PO.
- **Jatuh tempo** dihitung otomatis: tanggal invoice ditambah termin pembayaran PO.
- Invoice dengan jumlah tagihan 0 (misalnya diskon 100%) langsung berstatus Lunas.

### Status invoice

| Status | Arti |
| --- | --- |
| Draft | Belum bernomor; surat jalan belum dianggap tertagih |
| Terbit | Tagihan aktif, belum ada pembayaran terverifikasi |
| Dibayar sebagian | Sebagian sudah dibayar dan terverifikasi |
| Lunas (Closed) | Seluruh tagihan sudah dibayar |
| Di-void | Dibatalkan; surat jalannya kembali Belum ditagih |

Di daftar invoice, centang **Hanya yang lewat jatuh tempo** untuk melihat tagihan yang terlambat.

### Void invoice

Klik **Void** dan isi alasannya. Invoice tidak bisa di-void kalau masih ada pembayaran yang menunggu verifikasi (selesaikan dulu: verifikasi, tolak, atau hapus) atau sudah ada pembayaran terverifikasi.

## Pembayaran dan kwitansi

Pembayaran dicatat dulu, lalu diverifikasi. Hanya pembayaran terverifikasi yang mengurangi tagihan dan mendapat nomor kwitansi (KW-ACM/tahun/bulan/urutan). Satu invoice boleh dibayar beberapa kali (cicilan).

### Mencatat pembayaran

1. Buka invoice berstatus **Terbit** atau **Dibayar sebagian**, lalu klik **Catat Pembayaran**.
2. Isi **Tanggal bayar**, **Nominal**, **Metode pembayaran** (Transfer bank, Tunai, atau Giro), dan **Referensi** (nomor referensi bank atau nomor giro).
3. Klik **Simpan**. Pembayaran berstatus **Menunggu verifikasi**.

Nominal tidak boleh melebihi sisa tagihan, termasuk pembayaran lain yang masih menunggu verifikasi. Selama menunggu, pembayaran masih bisa diedit atau dihapus.

### Verifikasi atau tolak

Pengguna dengan hak verifikasi (bawaannya Finance) melihat angka di menu **Pembayaran** yang menunjukkan jumlah pembayaran yang menunggu. Buka pembayaran itu, cocokkan dengan mutasi bank atau uang yang diterima, lalu pilih:

- **Verifikasi**: pembayaran mendapat nomor kwitansi dan mengurangi tagihan. Invoice berubah menjadi **Dibayar sebagian** atau **Lunas (Closed)**.
- **Tolak**: isi alasannya. Pembayaran tidak dihitung.

### Status pembayaran

| Status | Arti |
| --- | --- |
| Menunggu verifikasi | Sudah dicatat, belum mengurangi tagihan |
| Terverifikasi | Mengurangi tagihan; kwitansi bisa dicetak |
| Ditolak | Tidak dihitung |
| Di-void | Pembayaran terverifikasi yang dibatalkan |

### Void pembayaran

Pembayaran terverifikasi bisa di-void dengan alasan, misalnya kalau giro ditolak bank. Tagihan invoice bertambah lagi, dan status invoice serta PO menyesuaikan otomatis.

### Kwitansi

Di halaman pembayaran terverifikasi, klik **Cetak Kwitansi Dot Matrix** atau **Cetak Kwitansi PDF (A4)**. Kwitansi memuat nominal beserta terbilangnya, nomor invoice dan PO, serta keterangan pelunasan atau cicilan ke-berapa.

## Cetak dokumen

Surat jalan, invoice, dan kwitansi bisa dicetak dalam dua cara. Tombol cetak hanya muncul untuk dokumen yang sudah terbit atau sudah di-void (kwitansi: pembayaran terverifikasi atau di-void) dan untuk pengguna yang punya hak cetak.

| Cara | Tombol | Hasil | Cocok untuk |
| --- | --- | --- | --- |
| Dot matrix | Cetak Dot Matrix | Halaman cetak di tab baru, kertas continuous form 9,5 x 5,5 inci, tanpa logo | Printer dot matrix untuk rangkap |
| A4 | Cetak PDF (A4) | File PDF dengan kop surat dan logo perusahaan | Dikirim lewat email atau dicetak di printer biasa |

### Mencetak dot matrix

1. Klik **Cetak Dot Matrix**. Halaman cetak terbuka di tab baru.
2. Klik **Cetak** di bagian atas halaman, pilih printer dot matrix, lalu cetak.
3. Klik **Kembali** untuk kembali ke dokumen.

Pastikan ukuran kertas di pengaturan printer sama dengan kertas yang terpasang. Coba cetak satu lembar dulu sebelum mencetak banyak.

### Dokumen yang di-void

Dokumen yang sudah di-void tetap bisa dicetak sebagai arsip. Hasil cetaknya diberi tanda **DIBATALKAN** beserta alasannya.

## Laporan

Aplikasi menyediakan 9 laporan di menu **Laporan**. Pilih laporan, atur filternya, lalu klik **Terapkan**. Hasilnya tampil di layar dan bisa diunduh dengan **Export Excel** atau **Export PDF**. Tombol export hanya muncul untuk pengguna yang punya hak cetak laporan (bawaannya Finance dan Manajemen).

| Laporan | Isi | Filter |
| --- | --- | --- |
| Ringkasan penjualan & konversi | Quotation terkirim dan yang jadi PO, win rate, nilai PO terbit | Periode; kelompokkan per klien, produk, atau bulan |
| PO Outstanding (Sisa Kirim) | Item PO terbit yang masih punya sisa kirim | Periode tanggal PO, klien, produk |
| Kebutuhan material | Total dan sisa kebutuhan material dari BOM PO terbit, dengan estimasi biaya sisa | Periode, klien, produk |
| Margin per PO | Nilai jual, HPP, margin, dan margin % per PO | Periode, klien, status |
| Riwayat harga material | Perubahan harga material: harga lama, baru, selisih, sumber, pengubah | Periode, material |
| Surat Jalan Belum Ditagih | Surat jalan terbit yang belum dibuatkan invoice, dengan umurnya | Periode, klien |
| Piutang & Aging | Sisa tagihan per invoice, dikelompokkan: belum jatuh tempo, 1–30, 31–60, lebih dari 60 hari | Per tanggal, klien |
| Penerimaan Kas & Kwitansi | Pembayaran terverifikasi per tanggal bayar, dengan total per metode | Periode, klien, metode |
| Rekap PPN & PPh 23 | DPP, tarif, dan nominal pajak per invoice | Periode, klien, jenis pajak |

Beberapa laporan berperiode menampilkan **Total tahun ke tahun** untuk membandingkan periode ini dengan periode yang sama tahun lalu. Laporan Piutang & Aging dihitung dari status pembayaran saat ini, bukan rekonstruksi piutang pada tanggal lampau.

## Administrasi

Bagian ini untuk Super Admin, dan untuk pengguna lain yang diberi hak mengelola pengguna atau role.

### Pengguna

Menu **Pengaturan > Pengguna**.

- **Tambah pengguna**: klik **+ Pengguna baru**, isi nama, email, password, konfirmasi password, dan role.
- **Ubah data**: klik **Edit**. Kosongkan kolom password kalau tidak ingin menggantinya.
- **Nonaktifkan**: pengguna tidak bisa masuk lagi dan sesinya yang sedang berjalan langsung diputus. Datanya tetap ada dan bisa diaktifkan kembali. Super Admin aktif terakhir tidak bisa dinonaktifkan.
- **Atur hak per pengguna**: klik **Atur hak**. Setiap hak bisa diatur **Ikut role**, **Izinkan**, atau **Tolak**. Pilihan ini hanya berlaku untuk pengguna itu dan menimpa hak dari role-nya.

### Role & hak akses

Menu **Pengaturan > Role & hak akses** menampilkan tabel hak per role: baris berisi modul, kolom berisi aksi (Tambah, Lihat, Ubah, Hapus, Setujui / Void, Cetak). Ada juga hak khusus **Material: Sinkronisasi ke Master Data**. Centang atau hilangkan centang, lalu klik **Simpan hak role**.

Aturan pengamanannya:

- Hak Super Admin selalu penuh dan tidak bisa diubah.
- Anda hanya bisa menambahkan hak yang Anda miliki sendiri. Mencabut hak selalu boleh.
- Role yang punya hak melebihi hak Anda tidak bisa Anda berikan ke pengguna lain.

### Jejak audit

Setiap dokumen transaksi mencatat siapa yang membuat, mengubah, mengirim, menerbitkan, menyetujui, memverifikasi, menolak, atau mem-void, beserta waktunya. Catatan ini ada di bagian **Riwayat** halaman detail dan tidak bisa diubah atau dihapus.

### Tarif pajak

Tarif PPN dan PPh 23 diatur oleh tim IT berdasarkan tanggal berlakunya. Dokumen menyimpan tarif yang berlaku pada tanggal dokumennya, sehingga perubahan tarif tidak mengubah dokumen lama. Kalau muncul pesan "Tarif PPN yang berlaku pada (tanggal) belum diatur", hubungi tim IT.

## Pesan yang sering muncul

Kolom Pesan berisi awal kalimat pesan; pesan di layar bisa lebih panjang, misalnya menyebut status dokumen atau angka sisanya.

| Pesan diawali dengan | Artinya | Yang perlu dilakukan |
| --- | --- | --- |
| Hanya draft yang bisa diubah atau dihapus | Dokumen sudah bernomor | PO: pakai Revisi. Dokumen lain: void lalu buat baru |
| Masa berlaku sudah lewat; perbarui sebelum mengirim | Tanggal Berlaku sampai sudah lewat | Edit draft quotation, ganti tanggalnya |
| Quotation sudah kedaluwarsa dan tidak bisa disetujui | Klien menjawab setelah masa berlaku habis | Duplikat quotation, kirim ulang |
| Hanya quotation Disetujui yang belum punya PO aktif yang bisa dijadikan PO | Quotation belum disetujui atau sudah punya PO | Tandai Disetujui dulu, atau buka PO yang sudah ada |
| Surat Jalan hanya bisa dibuat untuk PO yang berstatus Terbit | PO masih draft, ditutup, atau di-void | Terbitkan PO dulu |
| Jumlah melebihi sisa | Jumlah kirim lebih besar dari sisa pesanan | Kurangi jumlahnya, atau revisi PO kalau pesanan bertambah |
| Surat Jalan yang sudah ditagih tidak bisa di-void | Surat jalan sudah masuk invoice | Void invoice-nya dulu |
| PO yang sudah dikirim atau ditagih tidak bisa di-void | Sudah ada surat jalan atau invoice | Void invoice lalu surat jalannya dulu, atau pakai Revisi |
| Selesaikan (verifikasi/tolak/hapus) pembayaran yang menunggu verifikasi dulu | Invoice masih punya pembayaran menunggu | Verifikasi, tolak, atau hapus pembayaran itu |
| Nominal melebihi sisa tagihan | Pembayaran lebih besar dari sisa | Periksa nominal dan pembayaran lain yang menunggu |
| Data masih dipakai di dokumen lain, nonaktifkan saja | Data master sudah dipakai | Klik Nonaktifkan, bukan Hapus |
| Sesi berakhir | Halaman dibiarkan terlalu lama | Muat ulang halaman, lalu ulangi |
| Akses ditolak | Anda tidak punya hak untuk halaman itu | Minta hak ke Super Admin kalau memang perlu |
| Akun Anda dinonaktifkan | Akun dinonaktifkan Super Admin | Hubungi Super Admin |
