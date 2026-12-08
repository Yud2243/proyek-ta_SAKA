# Pilot Souvenir Pernikahan

Contoh ini menambahkan katalog dan artikel SAKA Hub ke situs HTML
Souvenir Pernikahan. Gunakan proyek Vercel Preview untuk menguji koneksi.

1. Salin `api/`, `assets/js/saka-catalog.js`, dan `artikel-terbaru.html` ke
   direktori yang sesuai di [repo website](https://github.com/Yud2243/souvenir-pernikahan).
2. Tambahkan blok berikut di dalam `<main>` pada beranda. Muat skrip sebelum
   `</body>`.

```html
<section id="saka-products" class="gs-section" aria-labelledby="saka-products-title" hidden>
  <div class="gs-container">
    <h2 id="saka-products-title">Pilihan Souvenir Terbaru</h2>
    <div class="gs-grid-3"></div>
  </div>
</section>
<section id="saka-articles" class="gs-section" aria-labelledby="saka-articles-title" hidden>
  <div class="gs-container">
    <h2 id="saka-articles-title">Artikel Terbaru</h2>
    <div class="gs-grid-3"></div>
  </div>
</section>
<script defer src="/assets/js/saka-catalog.js"></script>
```

3. Atur environment variable di Vercel Preview. `SAKA_BASE_URL` berisi URL HTTPS
   SAKA Hub, `SAKA_SITE_SLUG` berisi slug website, dan `SAKA_SITE_KEY` berisi
   kunci dari dashboard. Gunakan key di sisi server.
4. Uji tambah, edit, dan hapus konten, unggahan foto, serta kondisi API tidak
   tersedia. Pratinjau ini memuat konten dinamis di blok terpisah. Halaman artikel
   dinamis masih memakai `noindex` untuk pengujian.

Impor konten lama memakai salinan repo website di
`integrations/souvenir-pernikahan`. Lihat petunjuk impor di README SAKA Hub.
