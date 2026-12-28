'use strict';

const { renderArticleLinks } = require('./saka-article-links.cjs');

const escape = value => String(value ?? '').replace(/[&<>"']/g, character => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' })[character]);
const imagePath = /^\/assets\/images\/saka\/[a-f0-9]{64}-[a-z0-9]{12}\.(?:jpg|png|webp)$/;
const articlePath = /^\/blog\/[a-z0-9]+(?:-[a-z0-9]+)*$/;
const styles = [
  '*{box-sizing:border-box}body{margin:0;background:#fff;color:#152238;font:16px/1.65 "Plus Jakarta Sans",system-ui,sans-serif}',
  '.saka-crumbs{padding:1.1rem max(1rem,calc((100% - 58rem)/2));border-bottom:1px solid #e5dfd5;background:#faf8f4;color:#526681;font-size:.91rem;overflow-wrap:anywhere}.saka-crumbs a{color:inherit;text-decoration:none}.saka-crumbs span{margin:0 .35rem}',
  '.saka-editorial{width:min(100% - 2rem,54rem);margin:3rem auto 5rem}.saka-editorial h1,.saka-editorial h2,.saka-editorial h3{color:#10192a;line-height:1.3;letter-spacing:-.025em;overflow-wrap:anywhere}.saka-editorial h1{font-size:clamp(1.65rem,3.6vw,2.45rem);margin:0 0 .75rem}.saka-editorial h2{margin:2.5rem 0 1rem;padding-bottom:.55rem;border-bottom:1px solid #e3ebf3;font-size:1.35rem;scroll-margin-top:1rem}.saka-editorial h3{margin:1.65rem 0 .65rem;font-size:1.14rem}.saka-editorial p{margin:0 0 1rem;white-space:pre-wrap;overflow-wrap:anywhere;color:#3c4b62}',
  '.saka-byline{display:flex;align-items:center;flex-wrap:wrap;gap:.55rem 1rem;color:#556478;font-size:.88rem}.saka-byline span+span,.saka-byline time+span{border-inline-start:1px solid #d3dae2;padding-inline-start:1rem}.saka-byline img,.saka-author img{width:2rem;height:2rem;border-radius:50%;object-fit:cover}',
  '.saka-figure{max-width:44rem;margin:1.8rem auto 2.25rem;padding:.65rem;border:1px solid #dbe5f0;border-radius:1rem;background:#fff;overflow:hidden}.saka-figure img{display:block;width:100%;height:auto;border-radius:.8rem}.saka-figure figcaption{text-align:center;color:#576478;font-size:.91rem;padding:.7rem .4rem .15rem;margin-top:.55rem;border-top:1px solid #e1e8ef;overflow-wrap:anywhere}',
  '.saka-box{margin:1.6rem 0 2rem;padding:1.15rem 1.4rem;border-radius:.8rem;background:#f5f7f9}.saka-box strong,.saka-toc strong{display:block;font-size:1.1rem;margin-bottom:.6rem}.saka-summary{border-left:4px solid #d27600}.saka-box ul{list-style:none;padding:0;margin:.5rem 0}.saka-summary li{padding:.25rem 0 .25rem 1.65rem;position:relative}.saka-summary li:before{content:"✓";position:absolute;left:0;color:#a65c00;font-weight:700}.saka-also{border-left:4px solid #d8e0e8}.saka-also a,.saka-editorial p a{color:#9a5200;font-weight:700}',
  '.saka-toc{margin:2rem 0;padding:1.4rem 1.65rem;border-radius:1rem;border:1px solid #e5dfd5;background:#faf8f4}.saka-toc ol{margin:.4rem 0;padding-left:1.5rem}.saka-toc li{padding:.35rem 0}.saka-toc a{color:#213750;text-decoration:none}.saka-toc a:hover{text-decoration:underline}',
  '.saka-table{overflow-x:auto;margin:1.35rem 0 1.85rem;border:1px solid #dbe5f0;border-radius:.9rem}.saka-table table{border-collapse:collapse;width:100%;min-width:25rem;font-size:.94rem}.saka-table caption{padding:.7rem;color:#3c4b62}.saka-table th,.saka-table td{padding:.65rem .85rem;text-align:left;vertical-align:top;border-bottom:1px solid #e8eef3}.saka-table th{color:#0c1525;background:#f6f8fb}.saka-table tbody tr:nth-child(even){background:#f8fafc}',
  '.saka-faq{margin:.75rem 0;border:1px solid #dbe5f0;border-radius:1rem;padding:1rem 1.15rem}.saka-faq summary{cursor:pointer;font-weight:700}.saka-faq p{margin:.75rem 0 0}.saka-author{display:flex;gap:1rem;align-items:center;border:1px solid #dbe5f0}.saka-author img{width:3.7rem;height:3.7rem;flex:none}.saka-author p{margin:0}',
  '.saka-cta{background:linear-gradient(120deg,#0c2942,#203b88);color:#fff;border-radius:1rem;padding:1.6rem;margin:2rem 0;text-align:center}.saka-cta p{color:#eff5ff;margin:.5rem auto;max-width:38rem}.saka-cta a{display:inline-block;margin-top:.35rem;padding:.55rem .85rem;background:#b95e00;color:#fff;font-weight:750;border-radius:.5rem;overflow-wrap:anywhere}',
  '.saka-related ul{list-style:none;padding:0;display:grid;grid-template-columns:repeat(auto-fit,minmax(min(100%,14rem),1fr));gap:.8rem}.saka-related a{display:block;height:100%;border:1px solid #dde6f0;border-radius:.8rem;padding:.85rem;color:#203753;font-weight:700;text-decoration:none}.saka-related a:hover{text-decoration:underline}'
].join('');

function linksFor(entries, canonical) {
  const host = new URL(canonical).hostname;
  const result = new Map();
  for (const item of Array.isArray(entries) ? entries : []) {
    try {
      const url = new URL(item.url);
      if (url.protocol === 'https:' && [host, 'www.' + host].includes(url.hostname) && !url.port && !url.username
        && !url.password && !url.search && !url.hash && /^\/(?:blog|produk|paket)\/[a-z0-9-]+(?:\.html)?\/?$/.test(url.pathname)
        && item.title && url.pathname !== new URL(canonical).pathname) {
        result.set(url.pathname, item.title);
      }
    } catch {
      // Malformed or non-web links do not appear in the published article.
    }
  }
  return [...result];
}

function date(value) {
  return typeof value === 'string' && /^\d{4}-\d\d-\d\dT/.test(value) && Number.isFinite(Date.parse(value)) ? value : null;
}

function schemaFor(site, canonical, item, cover) {
  const published = date(item.template.published_at);
  const modified = date(item.template.modified_at);
  const origin = new URL(canonical).origin;
  const schema = {
    '@type': 'BlogPosting',
    '@id': canonical + '#article',
    mainEntityOfPage: { '@type': 'WebPage', '@id': canonical },
    headline: item.title,
    description: item.meta_description || item.excerpt || item.title,
    inLanguage: 'id-ID',
    publisher: { '@type': 'Organization', name: site.name, url: origin + '/' },
    ...(cover && { image: [origin + cover] }),
    ...(published && { datePublished: published }),
    ...(modified && { dateModified: modified }),
    ...(item.template.author && { author: { '@type': 'Person', name: item.template.author } }),
  };
  const breadcrumb = {
    '@type': 'BreadcrumbList',
    itemListElement: [
      { '@type': 'ListItem', position: 1, name: 'Beranda', item: origin + '/' },
      { '@type': 'ListItem', position: 2, name: 'Blog', item: origin + '/blog' },
      { '@type': 'ListItem', position: 3, name: item.title, item: canonical },
    ],
  };
  return JSON.stringify({ '@context': 'https://schema.org', '@graph': [schema, breadcrumb] }).replaceAll('<', '\\u003c');
}

function figure(src, caption, alt, eager = false) {
  if (!imagePath.test(src ?? '')) return '';
  return '<figure class="saka-figure"><img src="' + escape(src) + '" alt="' + escape(alt)
    + (eager ? '">' : '" loading="lazy">') + (caption ? '<figcaption>' + escape(caption) + '</figcaption>' : '') + '</figure>';
}

function table(block) {
  if (!Array.isArray(block.columns) || !Array.isArray(block.rows) || block.columns.length < 2
    || block.columns.length > 8 || block.rows.length === 0 || block.rows.length > 25
    || !block.rows.every(row => Array.isArray(row) && row.length === block.columns.length)) return '';
  const header = block.columns.map(cell => '<th scope="col">' + escape(cell) + '</th>').join('');
  const rows = block.rows.map(row => '<tr>' + row.map(cell => '<td>' + escape(cell) + '</td>').join('') + '</tr>').join('');
  return '<div class="saka-table"><table>' + (block.caption ? '<caption>' + escape(block.caption) + '</caption>' : '')
    + '<thead><tr>' + header + '</tr></thead><tbody>' + rows + '</tbody></table></div>';
}

function ctaFor(cta) {
  if (!cta || typeof cta.url !== 'string' || !cta.label) return '';
  let url;
  try { url = new URL(cta.url); } catch { return ''; }
  if (!['https:', 'http:'].includes(url.protocol) || url.username || url.password) return '';
  return '<aside class="saka-cta">' + (cta.title ? '<strong>' + escape(cta.title) + '</strong>' : '')
    + (cta.description ? '<p>' + escape(cta.description) + '</p>' : '')
    + '<a href="' + escape(url.href) + '">' + escape(cta.label) + '</a></aside>';
}

function renderArticleTemplate(site, canonical, item) {
  const data = item.template;
  if (!data || !articlePath.test(new URL(canonical).pathname) || !Array.isArray(data.blocks)) throw new Error('Invalid article template');

  const cover = imagePath.test(item.image ?? '') ? item.image : null;
  const related = linksFor(item.internal_links, canonical);
  const published = date(data.published_at);
  const words = [data.intro, ...data.blocks.flatMap(block => [block.text, block.answer]), data.conclusion]
    .filter(Boolean).join(' ').split(/\s+/).filter(Boolean).length;
  const remainingLinks = Array.isArray(item.internal_links) ? [...item.internal_links] : [];
  const inline = text => {
    const { body } = renderArticleLinks(text, remainingLinks, site.domain, escape);
    const used = new Set([...body.matchAll(/<a href="([^"]+)">/g)].map(match => match[1]));
    for (let index = remainingLinks.length - 1; index >= 0; index--) {
      try {
        if (used.has(escape(new URL(remainingLinks[index].url).pathname))) remainingLinks.splice(index, 1);
      } catch {
        remainingLinks.splice(index, 1);
      }
    }
    return body;
  };
  const introduction = inline(data.intro);
  const nav = [];
  const content = [];
  let sectionNumber = 0;
  let paragraphs = 1;
  const addHeading = (text, id) => {
    const label = ++sectionNumber + '. ' + escape(text);
    nav.push('<li><a href="#' + id + '">' + label + '</a></li>');
    content.push('<h2 id="' + id + '">' + label + '</h2>');
  };
  const addParagraph = text => {
    content.push('<p>' + inline(text) + '</p>');
    paragraphs++;
    if (paragraphs === 2 && related[0]) {
      const [url, title] = related[0];
      content.push('<aside class="saka-box saka-also"><strong>Baca juga</strong><a href="' + escape(url) + '">' + escape(title) + '</a></aside>');
    }
  };
  const faqs = [];
  data.blocks.forEach((block, index) => {
    if (block.type === 'heading') addHeading(block.text, 'bagian-' + (index + 1));
    if (block.type === 'subheading') content.push('<h3>' + escape(block.text) + '</h3>');
    if (block.type === 'paragraph') addParagraph(block.text);
    if (block.type === 'image') content.push(figure(block.image, block.caption, block.caption || item.title));
    if (block.type === 'table') content.push(table(block));
    if (block.type === 'faq') faqs.push('<details class="saka-faq"><summary>' + escape(block.text) + '</summary><p>' + escape(block.answer) + '</p></details>');
  });
  if (faqs.length) {
    addHeading('Pertanyaan yang sering ditanyakan', 'pertanyaan');
    content.push(faqs.join(''));
  }
  if (data.conclusion) {
    addHeading('Kesimpulan', 'kesimpulan');
    content.push('<p>' + escape(data.conclusion) + '</p>');
  }

  const authorPhoto = imagePath.test(data.author_photo ?? '') ? '<img src="' + escape(data.author_photo) + '" alt="">' : '';
  const authorCard = data.author ? '<aside class="saka-box saka-author">' + authorPhoto + '<div><strong>Ditulis oleh '
    + escape(data.author) + '</strong>' + (data.author_bio ? '<p>' + escape(data.author_bio) + '</p>' : '') + '</div></aside>' : '';
  const title = escape(item.title);
  const description = escape(item.meta_description || item.excerpt || item.title);
  const metadata = '<title>' + escape(item.meta_title || item.title) + ' | ' + escape(site.name) + '</title>'
    + '<meta name="description" content="' + description + '"><meta name="robots" content="index,follow">'
    + '<link rel="canonical" href="' + escape(canonical) + '"><meta property="og:type" content="article">'
    + '<meta property="og:title" content="' + title + '"><meta property="og:description" content="' + description + '">'
    + '<meta property="og:url" content="' + escape(canonical) + '">'
    + (cover ? '<meta property="og:image" content="' + escape(new URL(cover, canonical).href) + '">' : '')
    + (published ? '<meta property="article:published_time" content="' + escape(published) + '">' : '');
  const time = published ? '<time datetime="' + escape(published) + '">Dipublikasikan '
    + new Intl.DateTimeFormat('id-ID', { timeZone: 'Asia/Jakarta', dateStyle: 'long' }).format(new Date(published)) + '</time>' : '';
  const byline = '<div class="saka-byline">' + (data.author ? authorPhoto + '<span>Penulis ' + escape(data.author) + '</span>' : '')
    + time + '<span>Waktu baca ' + Math.max(1, Math.ceil(words / 200)) + ' menit</span></div>';
  const highlights = Array.isArray(data.highlights) && data.highlights.length
    ? '<aside class="saka-box saka-summary"><strong>Ringkasan</strong><ul>' + data.highlights.map(point => '<li>' + escape(point) + '</li>').join('') + '</ul></aside>' : '';
  const toc = nav.length ? '<nav class="saka-toc" aria-label="Daftar isi"><strong>Daftar Isi Artikel</strong><ol>' + nav.join('') + '</ol></nav>' : '';
  const more = related.length ? '<nav class="saka-related" aria-label="Artikel terkait"><h2>Artikel terkait</h2><ul>'
    + related.map(([url, label]) => '<li><a href="' + escape(url) + '">' + escape(label) + '</a></li>').join('') + '</ul></nav>' : '';

  return '<!doctype html><html lang="id"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">'
    + metadata + '<script type="application/ld+json">' + schemaFor(site, canonical, item, cover) + '</script><style>' + styles + '</style></head>'
    + '<body><nav class="saka-crumbs" aria-label="Breadcrumb"><a href="/">Beranda</a><span aria-hidden="true">/</span><a href="/blog">Blog</a><span aria-hidden="true">/</span>'
    + title + '</nav><main class="saka-editorial"><article><header><h1>' + title + '</h1>' + byline + '</header>'
    + figure(cover, data.cover_caption, data.cover_caption || item.title, true) + '<div class="article-body"><p>' + introduction + '</p>'
    + highlights + toc + content.join('') + '</div>' + authorCard + ctaFor(data.cta) + more + '</article></main></body></html>';
}

module.exports = { renderArticleTemplate };
