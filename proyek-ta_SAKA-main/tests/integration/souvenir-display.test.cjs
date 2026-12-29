const test = require('node:test');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const vm = require('node:vm');
const path = require('node:path');

const script = fs.readFileSync(path.join(__dirname, '../../../integrations/souvenir-pilot/assets/js/saka-catalog.js'), 'utf8');

class Element {
  constructor(tag) { this.tag = tag; this.children = []; this.hidden = false; this.textContent = ''; }
  appendChild(child) { this.children.push(child); return child; }
  replaceChildren(...children) { this.children = children; }
  querySelector(selector) { return selector === '.gs-grid-3' ? this.grid : null; }
}

async function render(products, articles, slug = '') {
  const productSection = new Element('section');
  const articleSection = new Element('section');
  productSection.hidden = articleSection.hidden = true;
  productSection.grid = new Element('div');
  articleSection.grid = new Element('div');
  const detail = slug ? new Element('article') : null;
  const document = {
    createElement: tag => new Element(tag),
    getElementById: id => ({ 'saka-products': productSection, 'saka-articles': articleSection, 'saka-article-detail': detail })[id],
  };
  const fetch = async url => ({ ok: true, json: async () => ({ data: url.endsWith('products') ? products : articles }) });
  vm.runInNewContext(script, { document, fetch, URL, URLSearchParams, location: { origin: 'https://souvenirpernikahan.web.id', search: slug ? '?slug=' + slug : '' }, encodeURIComponent });
  await new Promise(resolve => setImmediate(resolve));
  return { productSection, articleSection, detail, document };
}

test('new and edited content is rendered as text, and removed content disappears', async () => {
  const product = { name: '<img onerror=alert(1)>', description: 'Awal' };
  const article = { title: 'Panduan', slug: 'panduan', content: 'Isi awal' };
  let page = await render([product], [article], 'panduan');
  assert.equal(page.productSection.hidden, false);
  assert.equal(page.productSection.grid.children[0].children[0].children[0].textContent, product.name);
  assert.equal(page.detail.children.at(-1).textContent, 'Isi awal');
  page = await render([{ ...product, description: 'Diperbarui' }], [{ ...article, content: 'Isi baru' }], 'panduan');
  assert.equal(page.productSection.grid.children[0].children[0].children[1].textContent, 'Diperbarui');
  assert.equal(page.detail.children.at(-1).textContent, 'Isi baru');
  page = await render([], [], 'panduan');
  assert.equal(page.productSection.hidden, true);
  assert.equal(page.articleSection.hidden, true);
  assert.match(page.detail.textContent, /tidak ditemukan/);
});
