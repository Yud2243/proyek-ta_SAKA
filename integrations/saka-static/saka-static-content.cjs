'use strict';

const fs = require('node:fs');
const path = require('node:path');
const { renderArticleLinks } = require('./saka-article-links.cjs');

const escape = value => String(value ?? '').replace(/[&<>"']/g, character => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' })[character]);
const slugPattern = /^[a-z0-9]+(?:-[a-z0-9]+)*$/;
const assetPattern = /^\/assets\/images\/saka\/[a-f0-9]{64}-[a-z0-9]{12}\.(?:jpg|png|webp)$/;
const excluded = new Set(['scripts', 'api', 'node_modules', 'saka-dist', 'scratch', 'seo-audit', '_source']);
const styles = '.saka-content{max-width:1120px;margin:3rem auto;padding:0 1.25rem}.saka-grid{display:grid;gap:1.25rem;grid-template-columns:repeat(auto-fit,minmax(min(100%,230px),1fr))}.saka-card{border:1px solid #8885;padding:1rem;border-radius:.75rem}.saka-content img{display:block;width:100%;max-width:640px;height:auto;border-radius:.5rem}.saka-body{white-space:pre-wrap;overflow-wrap:anywhere}';
const contentCardClasses = new Set(['hl-package-item', 'hl-card', 'package-card-v3', 'card-wd', 'lb-card', 'package-card', 'saka-card', 'blog-card', 'article-card', 'hl-blog-card', 'lb-blog-card']);
const voidTags = new Set(['area', 'base', 'br', 'col', 'embed', 'hr', 'img', 'input', 'link', 'meta', 'param', 'source', 'track', 'wbr']);

function isRemovedLink(href, relative, site, deleted) {
  try {
    const url = new URL(href, 'https://' + site.domain + '/' + relative);
    const target = url.pathname.replace(/\/$/, '').replace(/\.html$/i, '');
    return url.protocol === 'https:' && url.host.replace(/^www\./, '') === site.domain && deleted.has(target);
  } catch {
    return false;
  }
}

function removeContentLinks(html, relative, site, deleted) {
  const matches = href => typeof href === 'string' && isRemovedLink(href, relative, site, deleted);
  const stack = [];
  const ranges = [];
  const tags = /<!--[\s\S]*?-->|<(?:script|style)\b[^>]*>[\s\S]*?<\/(?:script|style)\s*>|<\/?([a-z][\w:-]*)\b(?:[^"'<>]|"[^"]*"|'[^']*')*>/gi;
  for (const token of html.matchAll(tags)) {
    if (!token[1]) continue;
    const tag = token[1].toLowerCase();
    if (token[0].startsWith('</')) {
      const index = stack.findLastIndex(node => node.tag === tag);
      if (index < 0) continue;
      const node = stack[index];
      stack.length = index;
      if (node.remove) {
        const end = token.index + token[0].length;
        ranges.push({ start: node.start, end, replacement: node.unwrap ? html.slice(node.openEnd, token.index) : '' });
      }
      continue;
    }
    if (voidTags.has(tag) || token[0].endsWith('/>')) continue;
    const classes = /\sclass\s*=\s*(["'])(.*?)\1/is.exec(token[0])?.[2].split(/\s+/) ?? [];
    const node = { tag, start: token.index, openEnd: token.index + token[0].length, card: classes.some(name => contentCardClasses.has(name)), column: classes.some(name => /^col(?:-|$)/.test(name)) };
    if (tag === 'a' && matches(/\shref\s*=\s*(["'])(.*?)\1/is.exec(token[0])?.[2])) {
      const card = stack.findLastIndex(ancestor => ancestor.card);
      if (card >= 0) {
        const wrapper = stack[card - 1];
        const element = stack[card];
        const before = wrapper && html.slice(wrapper.openEnd, element.start).trim();
        const target = wrapper?.column && !before ? wrapper : element;
        target.remove = true;
      } else {
        const parent = stack.at(-1);
        const target = parent?.tag === 'li' && !html.slice(parent.openEnd, node.start).trim() ? parent : node;
        target.remove = true;
        target.unwrap = target === node && !classes.some(name => name === 'btn' || contentCardClasses.has(name));
      }
    }
    stack.push(node);
  }
  let result = '';
  let offset = 0;
  for (const range of ranges.sort((left, right) => left.start - right.start || right.end - left.end)) {
    if (range.start < offset) continue;
    result += html.slice(offset, range.start) + range.replacement;
    offset = range.end;
  }
  result += html.slice(offset);
  return result.replace(/(<script\b[^>]*\btype=["']application\/ld\+json["'][^>]*>)([\s\S]*?)(<\/script\s*>)/gi, (whole, opening, raw, closing) => {
    if (![...deleted].some(target => raw.includes(target))) return whole;
    let schema;
    try {
      schema = JSON.parse(raw);
    } catch {
      return whole;
    }
    const targetsProduct = item => item && typeof item === 'object' && [item.url, item['@id'], item.item, item.item?.url].some(matches);
    const prune = value => {
      if (Array.isArray(value)) return value.filter(item => !targetsProduct(item)).map(prune);
      if (value && typeof value === 'object') {
        for (const key of Object.keys(value)) value[key] = prune(value[key]);
      }
      return value;
    };
    return opening + '\n' + JSON.stringify(prune(schema), null, 2).replaceAll('<', '\\u003c') + '\n' + closing;
  });
}

function renderItem(root, site, type, slug, item) {
  const product = type === 'products';
  const title = product ? item?.name : item?.title;
  if (!slugPattern.test(slug) || typeof title !== 'string' || !title.trim()) throw new Error(`Invalid ${type} entry: ${slug}`);
  const folder = product ? site.products : 'blog';
  const relative = `${folder}/${slug}.html`;
  if (fs.existsSync(path.join(root, relative))) throw new Error(`Page already exists: ${relative}`);
  if (item.image && (!assetPattern.test(item.image) || !fs.statSync(path.join(root, item.image.slice(1)), { throwIfNoEntry: false })?.isFile())) throw new Error(`Invalid cover image: ${slug}`);
  const summary = product ? item.description : item.excerpt;
  const image = item.image ? `<img src="${escape(item.image)}" alt="${escape(title)}">` : '';
  let price = '';
  if (product) {
    const min = item.public_price;
    const max = item.public_price_max;
    if ((min !== undefined && (!Number.isFinite(min) || min < 0)) || (max !== undefined && (!Number.isFinite(max) || min === undefined || max < min))) throw new Error(`Invalid public price: ${slug}`);
    const rp = amount => 'Rp ' + amount.toLocaleString('id-ID');
    const display = min === undefined ? 'Hubungi kami untuk informasi harga.' : rp(min) + (max > min ? ` – ${rp(max)}` : '');
    price = `<p>${display}</p>`;
  }
  const url = `/${folder}/${slug}`;
  const canonical = `https://${site.domain}${url}`;
  const card = `<article class="saka-card">${image}<h3><a href="${url}">${escape(title)}</a></h3><p>${escape(summary)}</p>${price}</article>`;
  const { body, related } = product ? { body: escape(item.description), related: '' }
    : renderArticleLinks(item.content, item.internal_links, site.domain, escape);
  const page = !product && item.template
    ? require('./saka-article-template.cjs').renderArticleTemplate(site, canonical, item)
    : `<!doctype html><html lang="id"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>${escape(item.meta_title || title)} | ${escape(site.name)}</title><meta name="description" content="${escape(item.meta_description || summary || title)}"><link rel="canonical" href="${canonical}"><link rel="stylesheet" href="${escape(site.stylesheet)}"><style>${styles}</style></head><body><main class="saka-content"><nav aria-label="Navigasi"><a href="/">Beranda</a> · <a href="/${site.products}">Katalog</a> · <a href="/blog">Blog</a></nav><h1>${escape(title)}</h1>${image}${price}<div class="saka-body">${body}</div>${related}</main></body></html>`;
  return { relative, canonical, card, page };
}

function build(root, site, output = path.join(root, 'saka-dist'), manifest = JSON.parse(fs.readFileSync(path.join(root, 'saka-created-content.json'), 'utf8'))) {
  if (!/^[a-z0-9]+(?:[.-][a-z0-9]+)+$/.test(site.domain) || !['paket', 'produk'].includes(site.products)
    || !['paket.html', 'paket/index.html', 'produk/index.html'].includes(site.catalog) || !['blog.html', 'blog/index.html'].includes(site.blog)) throw new Error('Invalid site configuration');
  if (manifest.version !== 1 || ![manifest.products, manifest.articles].every(value => value && typeof value === 'object' && !Array.isArray(value))) throw new Error('Invalid content manifest');
  const products = Object.entries(manifest.products).map(([slug, item]) => renderItem(root, site, 'products', slug, item));
  const articles = Object.entries(manifest.articles).map(([slug, item]) => renderItem(root, site, 'articles', slug, item));
  const articleEdits = manifest.articleEdits ?? {};
  if (typeof articleEdits !== 'object' || Array.isArray(articleEdits)) throw new Error('Invalid article edits');
  const legacyArticles = Object.entries(articleEdits);
  const deletedProducts = manifest.deletedProducts ?? [];
  const deletedArticles = manifest.deletedArticles ?? [];
  const removedPaths = [];
  for (const [directory, slugs, items] of [[site.products, deletedProducts, manifest.products], ['blog', deletedArticles, manifest.articles]]) {
    if (!Array.isArray(slugs) || !slugs.every(slug => typeof slug === 'string' && slugPattern.test(slug)
      && !['index', 'blog', 'paket', 'produk'].includes(slug) && !Object.hasOwn(items, slug)
      && fs.statSync(path.join(root, directory, slug + '.html'), { throwIfNoEntry: false })?.isFile())) {
      throw new Error('Invalid deleted content for ' + directory);
    }
    removedPaths.push(...slugs.map(slug => '/' + directory + '/' + slug));
  }
  const deleted = new Set(removedPaths);

  function copy(from, to) {
    fs.mkdirSync(to, { recursive: true });
    for (const entry of fs.readdirSync(from, { withFileTypes: true })) {
      if (entry.name.startsWith('.') || excluded.has(entry.name) || ['saka-static-site.json', 'saka-created-content.json', 'vercel.json', 'package.json', 'package-lock.json'].includes(entry.name)) continue;
      const input = path.join(from, entry.name);
      const destination = path.join(to, entry.name);
      if (entry.isDirectory()) copy(input, destination);
      else if (entry.isFile()) {
        const relative = path.relative(root, input).split(path.sep).join('/');
        if (deleted.has('/' + relative.replace(/\.html$/, ''))) continue;
        if (deleted.size && relative.endsWith('.html')) {
          const html = fs.readFileSync(input, 'utf8');
          fs.writeFileSync(destination, removeContentLinks(html, relative, site, deleted));
        } else if (deleted.size && relative === 'sitemap.xml') {
          const sitemap = fs.readFileSync(input, 'utf8');
          fs.writeFileSync(destination, sitemap.replace(/<url\b[^>]*>[\s\S]*?<\/url>/gi, item => {
            const link = /<loc>([^<]+)<\/loc>/i.exec(item)?.[1].trim();
            return link && isRemovedLink(link, relative, site, deleted) ? '' : item;
          }));
        } else fs.copyFileSync(input, destination);
      }
    }
  }
  if (fs.existsSync(output)) throw new Error('Build output already exists');
  copy(root, output);
  if (legacyArticles.length) {
    const { editArticle, editArticleCards } = require('./saka-legacy-article.cjs');
    for (const [slug, edit] of legacyArticles) {
      if (deleted.has('/blog/' + slug)) continue;
      if (!slugPattern.test(slug) || ['index', 'blog'].includes(slug) || !edit || Array.isArray(edit)
        || typeof edit !== 'object' || !Object.entries(edit).every(([key, value]) => key === 'internal_links' ? Array.isArray(value)
          : ['title', 'excerpt', 'content', 'meta_title', 'meta_description', 'image'].includes(key) && typeof value === 'string')) throw new Error(`Invalid edit for ${slug}`);
      if (edit.image && (!assetPattern.test(edit.image) || !fs.statSync(path.join(root, edit.image.slice(1)), { throwIfNoEntry: false })?.isFile())) throw new Error(`Invalid cover image: ${slug}`);
      const file = path.join(output, 'blog', `${slug}.html`);
      fs.writeFileSync(file, editArticle(fs.readFileSync(file, 'utf8'), edit, site.domain, escape));
    }
    for (const listing of ['index.html', 'blog.html', 'blog/index.html']) {
      const file = path.join(output, listing);
      if (!fs.existsSync(file)) continue;
      fs.writeFileSync(file, editArticleCards(fs.readFileSync(file, 'utf8'), articleEdits, escape, site, listing));
    }
  }
  const section = (title, list) => list.length ? `<section class="saka-content"><h2>${title}</h2><div class="saka-grid">${list.map(item => item.card).join('')}</div></section>` : '';
  const catalog = section('Produk Terbaru', products);
  const blog = section('Artikel Terbaru', articles);

  function insert(file, marker, fragment) {
    if (!fragment) return;
    const target = path.join(output, file);
    const source = fs.readFileSync(target, 'utf8');
    if (!source.includes(marker)) throw new Error(`Missing insertion point: ${file}`);
    fs.writeFileSync(target, source.replace(marker, () => fragment + '\n' + marker));
  }
  if (catalog || blog) {
    insert('index.html', '</main>', `<style>${styles}</style>${catalog}${blog}`);
    if (catalog) insert(site.catalog, '</main>', `<style>${styles}</style>${catalog}`);
    if (blog) insert(site.blog, '</main>', `<style>${styles}</style>${blog}`);
  }
  const pages = [...products, ...articles];
  for (const item of pages) fs.writeFileSync(path.join(output, item.relative), item.page);
  insert('sitemap.xml', '</urlset>', pages.map(item => `<url><loc>${item.canonical}</loc></url>`).join('\n'));
}

if (require.main === module) {
  const root = path.resolve(__dirname, '..');
  build(root, JSON.parse(fs.readFileSync(path.join(root, 'saka-static-site.json'), 'utf8')));
}

module.exports = { build };
