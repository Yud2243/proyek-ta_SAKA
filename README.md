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

3. Untuk pengembangan aset Tailwind:

   ```powershell
   npm run dev
   ```

   Atau buat aset produksi dengan `npm run build`.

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

## API katalog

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
