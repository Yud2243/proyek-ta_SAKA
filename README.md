# SAKA Hub

Dashboard terpusat untuk mengelola katalog produk dan artikel pada website SAKA. Aplikasi ini dibangun dengan Laravel 10, Blade, Tailwind CSS, MySQL, dan REST API.

## Fitur

- Login berbasis peran: **Super Admin** dan **Admin**.
- CRUD website beserta API key untuk integrasi.
- CRUD produk: harga, deskripsi, foto utama, status, dan relasi ke satu atau beberapa website.
- CRUD artikel: konten, thumbnail, status publikasi, tanggal publikasi, serta metadata SEO.
- Pengaturan akses Admin per website.
- Riwayat aktivitas pengguna.
- REST API produk dan artikel per website dengan pembatasan laju request dan header API key.

## Menjalankan aplikasi

1. Jalankan `composer install` dan `npm ci`. Buat database MySQL `saka_hub`,
   salin `.env.example` menjadi `.env`, lalu sesuaikan konfigurasi MySQL lokal
   dan jalankan `php artisan key:generate`.
2. Jalankan migrasi, buat akun demo lokal, dan hubungkan penyimpanan foto:

   ```powershell
   C:\laragon\bin\php\php-8.1.10-Win32-vs16-x64\php.exe artisan migrate --seed
   C:\laragon\bin\php\php-8.1.10-Win32-vs16-x64\php.exe artisan storage:link
   ```

3. Buat file CSS dan JavaScript yang disajikan langsung oleh Laravel:

   ```powershell
   npm run build
   ```

   Jalankan lagi setelah mengubah CSS, JavaScript, atau kelas Tailwind di Blade.
   Untuk pengembangan dengan pembaruan otomatis, atur `SAKA_VITE_HMR=true` di
   `.env` lokal dan jalankan `npm run dev`. Kembalikan ke `false` untuk memakai
   file build dari Laragon.

4. Buka domain proyek melalui Laragon, atau jalankan:

   ```powershell
   C:\laragon\bin\php\php-8.1.10-Win32-vs16-x64\php.exe artisan serve
   ```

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

Pada **Website → Edit → Repo GitHub**, Super Admin bisa menyimpan pemilik repo, nama,
cabang, dan folder konten lalu mengecek akses baca. Repo publik dapat diperiksa
tanpa token. Untuk repo privat yang diizinkan, konfigurasi `GITHUB_TOKEN` di
lingkungan server. Pemeriksaan ini hanya mengambil daftar file.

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
GET    /api/v1/websites/{website-slug}/articles/{article-id}
PUT    /api/v1/websites/{website-slug}/articles/{article-id}
DELETE /api/v1/websites/{website-slug}/articles/{article-id}
POST   /api/v1/websites/{website-slug}/articles/import-markdown
```

Contoh login:

```json
{
  "username": "admin@saka.test",
  "password": "kata-sandi"
}
```

Gunakan `Authorization: Bearer {access_token}` untuk endpoint lainnya.
Admin hanya dapat melihat website yang diberikan kepadanya; akses website
diperiksa di backend. Admin dapat mengelola konten sebagai draft, sedangkan
perubahan harga dan status publikasi hanya dapat dilakukan Super Admin. Field
harga tidak dikirim pada respons API untuk Admin. Perubahan oleh Admin pada
konten yang sebelumnya sudah tayang otomatis mengubahnya kembali menjadi draft.
Super Admin dapat mengelola semua website aktif.

Endpoint katalog produk dan artikel menerima `search`, `category`, `status`,
dan `per_page` (maksimum 100). Upload cover menggunakan field multipart
`cover_image`; produk menerima beberapa gambar tambahan pada field `images[]`.
Import Markdown menerima satu atau beberapa file `.md`, `.markdown`, atau `.txt`
pada field `files[]`. Artikel hasil impor selalu berstatus draft dan slug
duplikat ditolak.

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
