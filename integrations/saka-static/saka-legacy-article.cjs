'use strict';

const getAttribute = (tag, name) => tag.match(new RegExp(`\\s${name}\\s*=\\s*(["'])(.*?)\\1`, 'i'))?.[2];

function setAttribute(tag, name, value, escape) {
  const attribute = new RegExp(`(\\s${name}\\s*=\\s*)(["'])[\\s\\S]*?\\2`, 'i');
  return tag.replace(attribute, (_, prefix) => `${prefix}"${escape(value)}"`);
}

function replaceBody(html, content, escape) {
  const start = /<div\b[^>]*>/gi;
  let opening;
  while ((opening = start.exec(html))) {
    const classes = getAttribute(opening[0], 'class')?.split(/\s+/) ?? [];
    if (!classes.includes('article-content') && !classes.includes('content-body')) continue;

    const tags = /<(\/?)div\b[^>]*>/gi;
    tags.lastIndex = start.lastIndex;
    let depth = 1;
    let tag;
    while ((tag = tags.exec(html))) {
      depth += tag[1] ? -1 : 1;
      if (depth === 0) {
        return html.slice(0, start.lastIndex) + `<div style="white-space:pre-wrap">${escape(content)}</div>` + html.slice(tag.index);
      }
    }
    break;
  }
  throw new Error('Article body is missing or unbalanced');
}

function editArticle(html, edit, domain, escape) {
  const { title, excerpt, content, meta_title, meta_description, image } = edit;
  if (title !== undefined) {
    const heading = /(<h1\b[^>]*>)[\s\S]*?(<\/h1\s*>)/i;
    if (!heading.test(html)) throw new Error('Article heading is missing');
    html = html.replace(heading, (_, open, close) => open + escape(title) + close);
  }
  if (content !== undefined) html = replaceBody(html, content, escape);
  if (meta_title !== undefined) html = html.replace(/(<title\b[^>]*>)[\s\S]*?(<\/title\s*>)/i, (_, open, close) => open + escape(meta_title || title) + close);
  if (image !== undefined) {
    const cover = /(<figure\b[^>]*class=["'][^"']*\barticle-featured-box\b[^"']*["'][^>]*>(?:(?!<\/figure>)[\s\S])*?)(<img\b[^>]*>)/i;
    if (!cover.test(html)) throw new Error('Article cover is missing');
    html = html.replace(cover, (_, start, tag) => start + setAttribute(tag, 'src', image, escape));
  }
  const imageUrl = image === undefined ? undefined : `https://${domain}${image}`;
  const social = {
    description: meta_description ?? excerpt,
    'og:title': title ?? meta_title,
    'twitter:title': title ?? meta_title,
    'og:description': meta_description ?? excerpt,
    'twitter:description': meta_description ?? excerpt,
    'og:image': imageUrl,
    'twitter:image': imageUrl,
  };
  html = html.replace(/<meta\b[^>]*>/gi, tag => {
    const key = getAttribute(tag, 'name') ?? getAttribute(tag, 'property');
    return Object.hasOwn(social, key) && social[key] !== undefined ? setAttribute(tag, 'content', social[key], escape) : tag;
  });

  return html.replace(/(<script\b[^>]*type=["']application\/ld\+json["'][^>]*>)([\s\S]*?)(<\/script\s*>)/gi, (original, open, json, close) => {
    let data;
    try { data = JSON.parse(json); } catch { return original; }
    const entries = Array.isArray(data?.['@graph']) ? data['@graph'] : [data];
    const posting = entries.find(item => [].concat(item?.['@type'] ?? []).some(type => type === 'BlogPosting' || type === 'Article'));
    if (!posting) return original;
    if (title !== undefined) posting.headline = title;
    if (meta_description !== undefined || excerpt !== undefined) posting.description = meta_description ?? excerpt;
    if (imageUrl !== undefined) posting.image = [imageUrl];
    if (content !== undefined) {
      if ('articleBody' in posting) posting.articleBody = content;
      if (entries !== data && Array.isArray(data['@graph'])) data['@graph'] = entries.filter(item => ![].concat(item?.['@type'] ?? []).includes('FAQPage'));
    }
    return open + '\n' + JSON.stringify(data, null, 2).replace(/</g, '\\u003c') + '\n' + close;
  });
}

function editArticleCards(html, edits, escape) {
  return html.replace(/<article\b[^>]*class=["'][^"']*\bblog-card\b[^"']*["'][^>]*>[\s\S]*?<\/article\s*>/gi, card => {
    const slug = card.match(/href=["']\/blog\/([a-z0-9-]+)(?:\.html)?\/?["']/i)?.[1];
    if (!slug || !Object.hasOwn(edits, slug)) return card;
    const { title, excerpt, image } = edits[slug];
    if (title !== undefined) {
      card = card.replace(/(<h2\b[^>]*class=["'][^"']*\bblog-card-title\b[^"']*["'][^>]*>\s*<a\b[^>]*>)[\s\S]*?(<\/a>\s*<\/h2>)/i, (_, open, close) => open + escape(title) + close);
      card = card.replace(/<a\b[^>]*aria-label=["'][^"']*["'][^>]*>/i, tag => setAttribute(tag, 'aria-label', title, escape));
    }
    if (excerpt !== undefined) card = card.replace(/(<p\b[^>]*class=["'][^"']*\bblog-card-excerpt\b[^"']*["'][^>]*>)[\s\S]*?(<\/p>)/i, (_, open, close) => open + escape(excerpt) + close);
    if (image !== undefined) card = card.replace(/<img\b[^>]*>/i, tag => setAttribute(tag, 'src', image, escape));
    return card;
  });
}

module.exports = { editArticle, editArticleCards };
