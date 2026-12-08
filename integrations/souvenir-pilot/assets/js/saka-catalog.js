(function () {
  'use strict';

  function node(tag, className, content) {
    const el = document.createElement(tag);
    if (className) el.className = className;
    if (content != null) el.textContent = content;
    return el;
  }

  function picture(url, alt) {
    if (!url) return null;
    try {
      const parsed = new URL(url, location.origin);
      if (!['https:', 'http:'].includes(parsed.protocol)) return null;
      const image = node('img');
      image.src = parsed.href;
      image.alt = alt || '';
      image.loading = 'lazy';
      image.width = 400;
      image.height = 300;
      return image;
    } catch { return null; }
  }

  async function load(type) {
    const response = await fetch('/api/catalog?type=' + type, { cache: 'no-store' });
    if (!response.ok) throw new Error('Katalog tidak tersedia');
    const result = await response.json();
    if (!Array.isArray(result.data)) throw new Error('Respons tidak valid');
    return result.data;
  }

  async function renderProducts() {
    const section = document.getElementById('saka-products');
    if (!section) return;
    try {
      const products = await load('products');
      const grid = section.querySelector('.gs-grid-3');
      products.forEach(function (product) {
        const card = node('article', 'gs-card gs-card--product');
        const image = picture(product.cover_image_url, product.name);
        if (image) {
          const wrapper = node('div', 'gs-card__image');
          wrapper.appendChild(image);
          card.appendChild(wrapper);
        }
        const body = node('div', 'gs-card__body');
        if (product.category) body.appendChild(node('span', 'gs-card__badge', product.category));
        body.appendChild(node('h3', 'gs-card__title', product.name));
        if (product.description) body.appendChild(node('p', 'gs-card__desc', product.description));
        body.appendChild(node('p', 'gs-card__price-note', 'Hubungi kami untuk informasi harga.'));
        const link = node('a', 'gs-button gs-button--primary gs-button--sm', 'Minta Penawaran');
        link.href = 'https://wa.me/6282131087971?text=' + encodeURIComponent('Halo, saya tertarik dengan ' + product.name + '.');
        link.target = '_blank';
        link.rel = 'noopener noreferrer';
        body.appendChild(link);
        card.appendChild(body);
        grid.appendChild(card);
      });
      if (products.length) section.hidden = false;
    } catch { /* Existing website content remains available. */ }
  }

  async function renderArticles() {
    const section = document.getElementById('saka-articles');
    if (!section) return;
    try {
      const articles = await load('articles');
      const grid = section.querySelector('.gs-grid-3');
      articles.forEach(function (article) {
        const card = node('article', 'gs-blog-card');
        const image = picture(article.cover_image_url, article.title);
        if (image) {
          const wrapper = node('div', 'gs-blog-card__image');
          wrapper.appendChild(image);
          card.appendChild(wrapper);
        }
        const body = node('div', 'gs-blog-card__body');
        const title = node('h3', 'gs-blog-card__title');
        const link = node('a', '', article.title);
        link.href = '/artikel-terbaru?slug=' + encodeURIComponent(article.slug);
        title.appendChild(link);
        body.appendChild(title);
        if (article.excerpt) body.appendChild(node('p', 'gs-blog-card__excerpt', article.excerpt));
        const read = node('a', 'gs-blog-card__link', 'Baca Artikel');
        read.href = link.href;
        body.appendChild(read);
        card.appendChild(body);
        grid.appendChild(card);
      });
      if (articles.length) section.hidden = false;
    } catch { /* Existing website content remains available. */ }
  }

  async function renderArticleDetail() {
    const container = document.getElementById('saka-article-detail');
    if (!container) return;
    const slug = new URLSearchParams(location.search).get('slug');
    if (!slug) {
      container.textContent = 'Artikel tidak ditemukan.';
      return;
    }
    try {
      const articles = await load('articles');
      const article = articles.find(function (item) { return item.slug === slug; });
      if (!article) {
        container.textContent = 'Artikel tidak ditemukan atau sudah tidak tersedia.';
        return;
      }
      document.title = article.title + ' | Souvenir Pernikahan';
      container.replaceChildren();
      container.appendChild(node('h1', '', article.title));
      const image = picture(article.cover_image_url, article.title);
      if (image) container.appendChild(image);
      const content = node('div', 'saka-article-content', article.content);
      container.appendChild(content);
    } catch {
      container.textContent = 'Artikel belum bisa dimuat. Silakan coba lagi nanti.';
    }
  }

  renderProducts();
  renderArticles();
  renderArticleDetail();
}());
