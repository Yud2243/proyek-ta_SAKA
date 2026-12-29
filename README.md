# SAKA Hub

Dashboard terpusat untuk mengelola katalog produk dan artikel pada website SAKA. Aplikasi ini dibangun dengan Laravel 10, Blade, Tailwind CSS, MySQL, dan REST API.

Catatan arsitektur dan status kebutuhan tersedia di [PROJECT_CONTEXT.md](./PROJECT_CONTEXT.md),
[TASKS.md](./TASKS.md), dan [docs/system-design.md](./docs/system-design.md).
Lihat prosedur publikasi di bawah untuk integrasi tujuh website dan verifikasi deployment.

## Fitur

- Login berbasis peran: **Super Admin** dan **Admin**.
- CRUD website beserta API key untuk integrasi dan konfigurasi repository GitHub
  khusus Super Admin (owner, repository, branch, folder konten/media, dan mapping
  field JSON). Token GitHub tidak pernah dimasukkan ke formulir atau dikirim ke
  browser.
- CRUD produk: harga, deskripsi, foto utama, status, dan relasi ke satu atau beberapa website.
- Harga katalog dipisah menjadi harga internal dan harga publik; API website hanya mengirim harga publik.
- CRUD artikel: konten, thumbnail, status publikasi, tanggal publikasi, serta metadata SEO.
- Pengaturan akses Admin per website.
- Riwayat aktivitas pengguna.
- REST API produk dan artikel per website dengan pembatasan laju request dan header API key.

## Menjalankan aplikasi

Folder utama repo adalah folder aplikasi Laravel. File `artisan`, `composer.json`, `package.json` dan folder `integrations` berada sejajar. Jalankan semua perintah dari folder ini.

### Memperbarui instalasi Laragon

Pertahankan `.env`, `APP_KEY`, database dan foto lokal. Bila sebelumnya hanya
memakai konfigurasi di subfolder, salin konfigurasi itu ke root jika belum ada.
Periksa juga lokasi foto di `storage/app/public`. Git tidak memindahkan file
yang diabaikan. Untuk virtual host Laragon, arahkan document root ke
`public` di folder utama.

```powershell
Set-Location C:\laragon\www\project_ta
git pull --ff-only
composer install
php artisan config:clear
php artisan view:clear
php artisan route:clear
php artisan migrate:status
```

Periksa koneksi database dan cadangkan data sebelum menjalankan migrasi baru.
Jalankan `php artisan storage:link` jika tautan foto belum ada. Bila memakai
Vite dalam mode pengembangan, hentikan proses lama sebelum membangun ulang aset.

```powershell
php artisan migrate
npm ci
npm run build
php artisan serve
```

### Instalasi baru

1. Jalankan `composer install` dan `npm ci`. Buat database MySQL `saka_hub`,
   salin `.env.example` menjadi `.env`, lalu sesuaikan konfigurasi MySQL lokal
   dan jalankan `php artisan key:generate`.
2. Jalankan migrasi, buat akun demo lokal, dan hubungkan penyimpanan foto:

   ```powershell
   php artisan migrate --seed
   php artisan storage:link
   ```

3. Untuk pengembangan aset Tailwind:

   ```powershell
   npm run dev
   ```

   Atau buat aset produksi dengan `npm run build`.

4. Buka domain proyek melalui Laragon, atau jalankan:

   ```powershell
   php artisan serve --host=127.0.0.1 --port=8001
   ```

## Impor otomatis artikel

Di lingkungan lokal, `php artisan serve` langsung memeriksa artikel baru
dan mengulang pemeriksaan setiap menit selama server berjalan. Artikel
diambil setelah halaman publik bisa dibuka. Saat sebuah website mulai
dipantau, SAKA mencatat alamat artikelnya untuk menghindari duplikat.
Tanggal artikel yang sudah terhubung juga diperiksa berkala dari halaman
publik. Artikel terbaru diperiksa lebih dulu dan artikel lama diperiksa
bergiliran. Jadwal yang tersimpan di SAKA mengikuti waktu yang dipilih di editor.

Jika membuka SAKA melalui Laragon, jalankan pemantau artikel dari folder
aplikasi SAKA di terminal PowerShell.

```powershell
php artisan saka:sync-articles --watch
```

Di server yang sudah menjalankan `php artisan schedule:run` setiap menit,
jadwal impor ikut berjalan.

## Impor Totebag

Dari folder aplikasi, jalankan `php artisan saka:import-totebag` untuk
menautkan repo Totebag dan mengisi produk, foto, serta artikel publik yang belum
ada. Perintah ini melewati entri yang sudah ada, sehingga bisa dijalankan ulang.
Pasang skrip build Totebag sebelum mengaktifkan publikasi. Skrip menghasilkan
daftar produk, data kategori, halaman detail, kartu blog dan sitemap.

## Publikasi artikel terjadwal

Pilih status **Terjadwal**, isi tanggal dan jam WIB, lalu simpan artikel.
Untuk artikel yang sudah tayang di website statis yang mendukungnya, SAKA
meminta deployment untuk menyembunyikan artikel sementara dan menayangkannya
kembali saat jadwal tiba. Membatalkan jadwal mengembalikan versi yang sudah tayang.
Jadwal bisa dibatalkan dari halaman edit. Jika kiriman gagal, penyebabnya tampil
di halaman edit dan SAKA mencoba lagi setelah lima menit.

Jalankan `php artisan migrate` setelah memperbarui proyek. Pemeriksaan jadwal
berjalan setiap menit lewat `php artisan serve` atau scheduler Laravel. Jika
membuka SAKA melalui Laragon, jalankan `php artisan saka:publish-scheduled-articles --watch`
dari folder aplikasi. Untuk website statis, artikel muncul setelah deployment
website selesai memproses commit dari SAKA.

## Template artikel lengkap

Form artikel baru menyiapkan profil penulis, keterangan foto sampul,
poin ringkasan, daftar isi, FAQ, kesimpulan, ajakan bertindak, dan tautan terkait.
Pilih **Pakai tabel** untuk menambah blok tabel. Pilih **Tanpa tabel** untuk
menyimpan artikel tanpa tabel. Format tabel memakai tanda `|` di antara sel.

Publikasi mengirim struktur artikel ke GitHub. Build website menerbitkan HTML,
canonical, JSON-LD `BlogPosting` dan `BreadcrumbList`, serta menambahkan URL
artikel ke sitemap. Google dapat menemukan URL melalui sitemap properti
website di Search Console.

Untuk website yang baru tersambung, periksa adaptor dengan
`php artisan saka:install-article-template nama-domain`. Tambahkan `--apply`
untuk memasangnya pada repo tujuan.

## Akun demo lokal

| Peran | Email | Kata sandi |
| --- | --- | --- |
| Super Admin | `superadmin@saka.test` | `password123` |

Seeder membuat akun ini hanya di lingkungan `local` atau `testing` dan hanya
jika emailnya belum ada. Gunakan kredensial tersendiri untuk lingkungan online.

## Pilot Souvenir Pernikahan

Daftarkan `souvenirpernikahan.web.id` di menu Website dengan slug
`souvenir-pernikahan`. Data MySQL dan file unggahan dikelola secara lokal.
Untuk menyalin konten dari repo website, jalankan di direktori SAKA Hub:

```powershell
git clone https://github.com/Yud2243/souvenir-pernikahan.git integrations/souvenir-pernikahan
php artisan saka:import-souvenir
php artisan saka:import-souvenir --apply
```

Perintah tanpa `--apply` hanya membaca konten. Impor hanya berjalan di MySQL
lokal dan melewati konten yang sudah terdaftar. Dari dashboard, pilih website
dan buka **Pratinjau lokal** untuk memeriksa konten terbit. Contoh sambungan
untuk situs publik ada di [folder pilot Vercel](integrations/souvenir-pilot/README.md).

## API katalog

### API dashboard CMS

Endpoint berikut memakai token personal Sanctum. Login menerima email akun pada
field `username` (akun saat ini menggunakan email sebagai identitas login).
Simpan token hanya di klien tepercaya dan kirim menggunakan header Bearer.
Token kedaluwarsa setelah 120 menit secara default; atur `SANCTUM_EXPIRATION`
di environment server untuk mengubah durasinya.

```text
POST   /api/v1/auth/login
GET    /api/v1/auth/me
POST   /api/v1/auth/logout
GET    /api/v1/websites

GET    /api/v1/websites/{website-slug}/products
POST   /api/v1/websites/{website-slug}/products
GET    /api/v1/websites/{website-slug}/products/{product-id}
PUT    /api/v1/websites/{website-slug}/products/{product-id}
DELETE /api/v1/websites/{website-slug}/products/{product-id}

GET    /api/v1/websites/{website-slug}/articles
POST   /api/v1/websites/{website-slug}/articles
POST   /api/v1/websites/{website-slug}/articles/{article-id}/publish
GET    /api/v1/websites/{website-slug}/articles/{article-id}
PUT    /api/v1/websites/{website-slug}/articles/{article-id}
DELETE /api/v1/websites/{website-slug}/articles/{article-id}
POST   /api/v1/websites/{website-slug}/articles/import-markdown

PUT    /api/v1/websites/{website-slug}/admins/{user-id}/permissions
DELETE /api/v1/websites/{website-slug}/admins/{user-id}
GET    /api/v1/websites/{website-slug}/repository
PUT    /api/v1/websites/{website-slug}/repository
GET    /api/v1/websites/{website-slug}/repository/json?path=products/catalog.json
PUT    /api/v1/websites/{website-slug}/repository/json
POST   /api/v1/websites/{website-slug}/repository/images
```

Contoh login:

```json
{
  "username": "admin@saka.test",
  "password": "kata-sandi"
}
```

Gunakan `Authorization: Bearer {access_token}` untuk endpoint lainnya.
Super Admin mengatur permission Admin per website lewat halaman Pengguna &
akses atau endpoint permissions.
Permission yang tersedia: `view_website`, `read_catalog`, `create_product`,
`update_product`, `delete_product`, `view_internal_price`, `update_price`,
`upload_product_image`, `read_json`, `read_article`, `create_article`,
`update_article`, `delete_article`, `import_markdown`, `upload_article_image`,
`publish_catalog`, `publish_article`, dan `view_own_activity`. Permission dicek
di backend dashboard dan API; akses Admin yang belum diberi permission ditolak.

Admin tanpa `view_internal_price` tidak menerima harga pada payload produk.
JSON Reader menyamarkan field harga dan tidak mengirim `raw_json` untuk Admin
tanpa permission harga. Admin tanpa `publish_catalog` atau `publish_article`
hanya dapat menyimpan draft; edit konten yang sudah tayang mengembalikannya ke
draft. Super Admin memperoleh semua permission dan dapat memilih semua website
aktif.

Produk menyimpan `price`/`price_max` sebagai harga internal dan
`public_price`/`public_price_max` sebagai harga yang boleh ditampilkan website.
API website dan pratinjau lokal hanya menggunakan harga publik. Migrasi harga
publik baru tidak menyalin nilai harga lama; Super Admin harus mengisi harga
publik secara sengaja agar data internal lama tidak terpublikasi otomatis.

Endpoint katalog produk dan artikel menerima `search`, `category`, `status`,
dan `per_page` (maksimum 100). Upload cover menggunakan field multipart
`cover_image`; produk menerima beberapa gambar tambahan pada field `images[]`.
Import Markdown menerima satu atau beberapa file `.md`, `.markdown`, atau `.txt`
pada field `files[]`. Artikel hasil impor selalu berstatus draft dan slug
duplikat ditolak.

Konfigurasi repository GitHub (owner, repository, branch, folder katalog, dan
folder artikel serta `field_mapping`) hanya dapat diubah Super Admin.
`image_directory` juga dikonfigurasi per repository; endpoint unggah memakai
subfolder `products` atau `articles`, nama file acak, validasi tipe/ukuran, dan
permission upload terkait. Respons memberikan path dan URL GitHub untuk
direferensikan oleh konten. Commit gambar tetap berstatus live `unverified`.
`field_mapping` memakai nama field internal sebagai key dan path bertitik pada
JSON sumber sebagai value, misalnya `{"name":"display.title","price":"pricing.amount"}`.
JSON Reader mengembalikan `mapped_products` selain konten asli, sehingga field
yang tidak dikelola tetap tersedia. Admin tanpa izin harga tidak menerima field
harga hasil mapping maupun nilai sumbernya. Token GitHub disimpan sebagai
environment variable di server dan tidak dikirim ke klien. JSON
Reader hanya menerima file `.json` di dalam folder katalog yang dikonfigurasi.
JSON publishing memeriksa SHA terbaru sebelum commit dan mengembalikan konflik
`409` bila file berubah. Respons `202` menandakan commit berhasil, bukan bahwa
deployment atau website production sudah terverifikasi.
## Publikasi dan verifikasi tujuh website

Untuk Pernikahan, Hampers, Parcel, Goodie Bag, Wisuda, Souvenir Lebaran dan
Totebag, formulir dan REST memakai layanan publikasi website yang sama. POST
dengan status `published`, pembaruan dan penghapusan online memerlukan izin
publikasi untuk satu website per pengiriman. Simpan `draft` untuk bekerja
lokal. URL online dipertahankan saat mengganti judul. Gunakan editor blok di
dashboard untuk mengubah struktur artikel. Hanya harga publik yang dikirim.
Endpoint publish artikel memakai manifest situs terdaftar. Target lain tetap
menggunakan Markdown. Status `publication_status` membedakan perubahan lokal,
draft, perubahan tanpa commit baru, dan commit yang berhasil.

1. Pasang perubahan di masing-masing repo website terlebih dahulu. Gunakan
   Node 22 atau 24, `npm ci` dan perintah `buildCommand` pada `vercel.json`
   dari checkout bersih. Periksa hasil di `saka-dist`. Pertahankan variabel
   sistem Vercel `VERCEL_GIT_COMMIT_SHA` untuk menghasilkan `saka-release.json`.
2. Cocokkan pemilik, penamaan repo dan branch di SAKA. Gunakan `master`
   untuk Wisuda dan `main` untuk enam website lain. Berikan akses tulis
   Contents untuk repo tujuan pada token server masing-masing.
3. Dari root repo, jalankan `php artisan migrate` dan
   `php artisan optimize:clear`. Jalankan scheduler Laravel setiap menit
   atau `php artisan schedule:work` di lingkungan lokal.
4. Lihat bagian **Status publikasi terbaru** di dashboard. Jalankan
   `php artisan saka:verify-publications` untuk memeriksa antrean secara
   manual. Verifikasi mengecek SHA build, URL daftar, H1 dan status HTTP
   detail. Penghapusan membutuhkan detail 404/410 serta hilangnya tautan.
   Perubahan yang tertimpa deployment lain sebelum diperiksa dapat
   berstatus belum terverifikasi setelah 30 menit. Periksa log Vercel
   dan isi situs sebelum mengirim ulang.

Untuk menyiapkan salinan uji, jalankan `node integrations/setup-tests.cjs`
dari root repo dashboard. Skrip tidak menimpa checkout yang sudah ada.
Dari root repo jalankan `php vendor/bin/phpunit` dengan SQLite
pengujian dan `node --test tests/integration/*.cjs integrations/saka-static/*.test.cjs`.
Tes REST memalsukan HTTP GitHub dan tidak menerbitkan data.

## Token per website

Token dapat dipisahkan berdasarkan domain website melalui file `.env` server:

| Website | Variabel token |
| --- | --- |
| souvenirpernikahan.web.id | `GITHUB_TOKEN_PERNIKAHAN` |
| hamperslebaran.biz.id | `GITHUB_TOKEN_HAMPERS` |
| souvenirwisuda.web.id | `GITHUB_TOKEN_WISUDA` |
| parcellebaran.web.id | `GITHUB_TOKEN_PARCEL` |
| goodiebag.web.id | `GITHUB_TOKEN_GOODIEBAG` |
| souvenirlebaran.web.id | `GITHUB_TOKEN_SOUVENIR_LEBARAN` |
| totebag.my.id | `GITHUB_TOKEN_TOTEBAG` |

Token khusus domain diprioritaskan. Jika kosong atau domain tidak tercantum,
SAKA memakai `GITHUB_TOKEN` lama sebagai cadangan, jika tersedia. Gunakan token
dengan akses hanya ke repo yang dibutuhkan; jangan masukkan token ke Git atau
bagikan melalui chat. Setelah mengubah `.env`, perbarui cache konfigurasi jika
server menggunakan config cache. Pengaturan token saja tidak memasang integrasi
website atau menjamin deployment berhasil.

Logout mencabut token yang sedang digunakan. Respons API menggunakan JSON;
validasi mengembalikan HTTP `422`, akses tanpa token `401`, dan website yang
tidak tersedia atau tidak dimiliki Admin `404`.

Setelah Super Admin menambahkan website, gunakan slug website dan API key yang tampil pada form edit website.

```text
GET /api/v1/sites/{website-slug}/products
GET /api/v1/sites/{website-slug}/articles
X-Site-Key: {api-key-website}
```

Contoh:

```text
GET http://localhost/api/v1/sites/hampers-lebaran/products
X-Site-Key: API_KEY_DARI_DASHBOARD
```

Endpoint hanya memberikan konten berstatus `published` untuk website aktif.
Artikel dengan tanggal publikasi di masa depan belum ditampilkan. Respons JSON
berisi objek `website` (nama, slug, dan domain) dan array `data`. Respons `401`
menunjukkan API key tidak valid; website tidak ditemukan atau tidak aktif menghasilkan
`404`, dan permintaan berlebihan dapat menghasilkan `429`. Saat ini kedua endpoint
mengembalikan seluruh hasil yang sesuai tanpa pagination.
Setelah API key diverifikasi, setiap website memiliki jatah 60 permintaan per menit
untuk produk dan artikel secara gabungan. Ada juga batas pengaman 600 permintaan per
menit per alamat IP, termasuk permintaan dengan key yang salah. Beberapa website yang
berbagi IP masih berbagi batas pengaman tersebut. Konfigurasi proxy terpercaya dan
cache bersama perlu diperiksa saat deployment agar pembatasan bekerja dengan benar.

API key harus disimpan di server masing-masing website dan dikirim melalui backend,
bukan ditanam dalam JavaScript browser. CORS bukan pengganti autentikasi dan tidak
membatasi permintaan antarserver. Origin browser yang diizinkan dikonfigurasi dalam
`CORS_ALLOWED_ORIGINS` di `.env`, dipisahkan dengan koma. Daftar awal mencakup tujuh
domain yang diberikan dengan HTTPS. Origin harus cocok tepat: `www`, HTTP, port,
dan domain staging perlu ditambahkan secara terpisah bila memang digunakan. Perubahan
konfigurasi perlu diikuti pembaruan cache konfigurasi jika cache digunakan.

## Menjalankan tes dengan aman

Tes aplikasi hanya boleh memakai SQLite dalam memori; tes menolak konfigurasi
database lain untuk mencegah tabel database utama terhapus. Aktifkan ekstensi
`pdo_sqlite`, lalu jalankan:

```powershell
C:\laragon\bin\php\php-8.1.10-Win32-vs16-x64\php.exe -d extension=php_pdo_sqlite.dll vendor\phpunit\phpunit\phpunit
```

Perintah di atas mengaktifkan ekstensi untuk proses tersebut jika tersedia. Bersihkan
cache konfigurasi terlebih dahulu apabila tes melaporkan konfigurasi database yang
tidak sesuai. Jangan jalankan `migrate:fresh` pada database yang berisi data penting.

## Struktur akses

- **Super Admin** dapat mengelola seluruh website, produk, artikel, akun Admin, dan hak akses.
- **Admin** hanya dapat melihat dan mengelola produk maupun artikel pada website yang diberikan kepadanya.
