'use strict';

const test = require('node:test');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const os = require('node:os');
const path = require('node:path');
const { build } = require('./saka-static-content.cjs');

for (const [directory, domain, name, products, catalog, blog, stylesheet = '/assets/css/style.css'] of [
  ['hampers-lebaran', 'hamperslebaran.biz.id', 'Hampers Lebaran', 'paket', 'paket.html', 'blog.html'],
  ['parcel-lebaran', 'parcellebaran.web.id', 'Parcel Lebaran', 'paket', 'paket.html', 'blog.html'],
  ['goodebag-custom', 'goodiebag.web.id', 'Goodie Bag', 'produk', 'produk/index.html', 'blog/index.html'],
  ['souvenir-wisudaa', 'souvenirwisuda.web.id', 'Souvenir Wisuda', 'paket', 'paket.html', 'blog.html'],
  ['website-lebaran', 'souvenirlebaran.web.id', 'Souvenir Lebaran', 'paket', 'paket/index.html', 'blog/index.html', '/assets/css/base.css'],
]) {
  test(`builds new product and article pages for ${name}`, t => {
    const root = path.resolve(__dirname, '..', directory);
    const staging = fs.mkdtempSync(path.join(os.tmpdir(), 'saka-static-'));
    t.after(() => {
      if (path.dirname(staging) === os.tmpdir() && /^saka-static-[a-z0-9]+$/i.test(path.basename(staging))) fs.rmSync(staging, { recursive: true, force: true });
    });
    const output = path.join(staging, 'dist');
    const deletedProduct = {
      'hampers-lebaran': 'hampers-custom',
      'parcel-lebaran': 'parcel-premium',
      'goodebag-custom': 'goodie-bag-seminar-kanvas',
      'souvenir-wisudaa': 'paket-boneka-wisuda',
      'website-lebaran': 'hemat',
    }[directory];
    const sitemap = fs.readFileSync(path.join(root, 'sitemap.xml'), 'utf8');
    const legacyArticles = fs.readdirSync(path.join(root, 'blog'))
      .filter(file => /^[a-z0-9-]+\.html$/.test(file) && file !== 'index.html')
      .map(file => path.basename(file, '.html'))
      .filter(slug => sitemap.includes('/blog/' + slug + '</loc>'));
    const editedArticle = directory === 'website-lebaran' ? 'ide-hampers-lebaran-makanan' : legacyArticles[0];
    const deletedArticle = legacyArticles.find(slug => slug !== editedArticle);
    assert.ok(editedArticle && deletedArticle);
    build(root, { domain, name, products, catalog, blog, stylesheet }, output, {
      version: 1,
      products: { 'saka-produk-uji': { name: 'Produk & Foto', public_price: 59000 } },
      articles: {
        'saka-artikel-uji': { title: 'Artikel Uji', content: 'Isi artikel.' },
        'saka-template-uji': {
          title: 'Bandingkan bordir dan sablon', excerpt: 'Perbandingan teknik.',
          internal_links: [{ url: 'https://' + domain + '/blog/saka-artikel-uji', title: 'Artikel uji', anchor: 'konten terkait' }],
          template: {
            author: 'Penulis Uji', intro: 'Lihat konten terkait untuk pilihan bahan.',
            highlights: ['Periksa sampel.'], conclusion: 'Bandingkan sampel.',
            published_at: '2026-12-24T08:00:00+07:00', modified_at: '2026-12-24T08:00:00+07:00',
            blocks: [
              { type: 'heading', text: 'Perbandingan' },
              { type: 'subheading', text: 'Detail hasil' },
              { type: 'paragraph', text: 'Hasil uji dua teknik.' },
              { type: 'table', columns: ['Teknik', 'Hasil'], rows: [['Bordir', 'Bertekstur']] },
              { type: 'faq', text: 'Apakah perlu sampel?', answer: 'Ya.' },
            ],
            cta: { title: 'Konsultasi', label: 'Hubungi kami', url: 'https://example.com/kontak' },
          },
        },
      },
      deletedProducts: [deletedProduct],
      deletedArticles: [deletedArticle],
      articleEdits: { [editedArticle]: { title: 'Judul terbit baru', content: 'Isi artikel yang diperbarui.' } },
    });
    const html = relative => fs.readFileSync(path.join(output, relative), 'utf8');
    assert.match(html(`${products}/saka-produk-uji.html`), /<h1>Produk &amp; Foto<\/h1>/);
    assert.match(html(catalog), new RegExp(`/${products}/saka-produk-uji`));
    assert.match(html(blog), /\/blog\/saka-artikel-uji/);
    assert.match(html('blog/saka-artikel-uji.html'), /Isi artikel\./);
    assert.match(html('sitemap.xml'), /\/blog\/saka-artikel-uji/);
    const templatePage = html('blog/saka-template-uji.html');
    assert.match(templatePage, /Daftar Isi Artikel/);
    assert.match(templatePage, /<h3>Detail hasil<\/h3>/);
    assert.match(templatePage, /<th scope="col">Teknik<\/th>/);
    assert.match(templatePage, /<summary>Apakah perlu sampel\?<\/summary>/);
    assert.match(templatePage, /<a href="\/blog\/saka-artikel-uji">konten terkait<\/a>/);
    assert.match(templatePage, /<a href="https:\/\/example.com\/kontak">Hubungi kami<\/a>/);
    const schema = JSON.parse(/<script type="application\/ld\+json">([^<]+)<\/script>/.exec(templatePage)[1]);
    assert.equal(schema['@graph'][0]['@type'], 'BlogPosting');
    assert.equal(schema['@graph'][0].datePublished, '2026-12-24T08:00:00+07:00');
    assert.equal(schema['@graph'][0].mainEntityOfPage['@id'], 'https://' + domain + '/blog/saka-template-uji');
    assert.equal(schema['@graph'][0].author.name, 'Penulis Uji');
    assert.equal(schema['@graph'][1]['@type'], 'BreadcrumbList');
    assert.match(html('sitemap.xml'), /\/blog\/saka-template-uji<\/loc>/);
    assert.equal(fs.existsSync(path.join(output, products, deletedProduct + '.html')), false);
    assert.equal(fs.existsSync(path.join(root, products, deletedProduct + '.html')), true);
    const link = new RegExp('href=["\\x27][^"\\x27]*\\b' + deletedProduct + '(?:\\.html)?["\\x27]', 'i');
    assert.doesNotMatch(html(catalog), link);
    assert.doesNotMatch(html('index.html'), link);
    assert.doesNotMatch(html('sitemap.xml'), new RegExp('/' + products + '/' + deletedProduct + '(?:\\.html)?</loc>'));
    assert.match(html('blog/' + editedArticle + '.html'), /<h1[^>]*>Judul terbit baru<\/h1>/);
    assert.match(html('blog/' + editedArticle + '.html'), /Isi artikel yang diperbarui/);
    if (directory === 'website-lebaran' && fs.existsSync(path.join(root, 'blog.html'))) {
      assert.equal(html('blog.html').includes('>Judul terbit baru</a>'), true);
      assert.equal(html('blog/index.html').includes('>Judul terbit baru</a>'), true);
    }
    assert.equal(fs.existsSync(path.join(output, 'blog', deletedArticle + '.html')), false);
    assert.equal(new RegExp('href=["\\x27](?:[^"\\x27]*/)?' + deletedArticle + '(?:\\.html)?["\\x27]', 'i').test(html(blog)), false);
    assert.doesNotMatch(html('sitemap.xml'), new RegExp('/blog/' + deletedArticle + '(?:\\.html)?</loc>'));
  });
}

test('edits an imported Goodie Bag article and its blog card', t => {
  const root = path.resolve(__dirname, '..', 'goodebag-custom');
  const site = JSON.parse(fs.readFileSync(path.join(root, 'saka-static-site.json'), 'utf8'));
  const staging = fs.mkdtempSync(path.join(os.tmpdir(), 'saka-static-'));
  t.after(() => {
    if (path.dirname(staging) === os.tmpdir() && /^saka-static-[a-z0-9]+$/i.test(path.basename(staging))) fs.rmSync(staging, { recursive: true, force: true });
  });
  const slug = 'goodie-bag-ultah';
  const detail = `blog/${slug}.html`;
  const title = 'Judul Goodie Bag & Variasi';
  const output = path.join(staging, 'dist');
  build(root, site, output, {
    version: 1, products: {}, articles: {}, articleEdits: { [slug]: { title } },
  });
  const page = fs.readFileSync(path.join(output, detail), 'utf8');
  const listing = fs.readFileSync(path.join(output, site.blog), 'utf8');
  const source = fs.readFileSync(path.join(root, detail), 'utf8');
  assert.match(page, /<h1[^>]*>Judul Goodie Bag &amp; Variasi<\/h1>/);
  assert.match(listing, /href="\/blog\/goodie-bag-ultah"[^>]*>Judul Goodie Bag &amp; Variasi<\/a>/);
  assert.equal(page.split('<div class="article-content mt-4">')[1], source.split('<div class="article-content mt-4">')[1]);
});
