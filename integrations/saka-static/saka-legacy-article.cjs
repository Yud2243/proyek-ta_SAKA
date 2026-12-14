'use strict';

const { renderArticleLinks } = require('./saka-article-links.cjs');
const bodyClasses = new Set(['article-content', 'content-body', 'article-body', 'hl-article-body', 'lb-article-body', 'prose']);
const cardClasses = new Set(['blog-card', 'article-card', 'hl-blog-card', 'hl-card', 'card-wd', 'lb-blog-card', 'lb-card']);

const getAttribute = (tag, name) => tag.match(new RegExp(`\\s${name}\\s*=\\s*(["'])(.*?)\\1`, 'i'))?.[2];

function setAttribute(tag, name, value, escape) {
  const attribute = new RegExp(`(\\s${name}\\s*=\\s*)(["'])[\\s\\S]*?\\2`, 'i');
  return tag.replace(attribute, (_, prefix) => `${prefix}"${escape(value)}"`);
}

function endTag(html, name, offset) {
  const tags = new RegExp('<(\\/?)(?:' + name + ')\\b[^>]*>', 'gi');
  tags.lastIndex = offset;
  let depth = 1;
  let tag;
  while ((tag = tags.exec(html))) {
    depth += tag[1] ? -1 : 1;
    if (depth === 0) return tag;
  }
  return null;
}

function replaceBody(html, edit, domain, escape) {
  const tags = /<(div|article)\b[^>]*>/gi;
  let opening;
  while ((opening = tags.exec(html))) {
    const classes = getAttribute(opening[0], 'class')?.split(/\s+/) ?? [];
    if (!classes.some(name => bodyClasses.has(name))) continue;
    const closing = endTag(html, opening[1], tags.lastIndex);
    if (!closing) break;
    const previous = html.slice(tags.lastIndex, closing.index);
    const hero = previous.match(/^\s*<figure\b[^>]*>[\s\S]*?<\/figure\s*>/i)?.[0]
      ?? previous.match(/^[\s\S]*?<\/h1\s*>(?:(?!<h[2-4]\b)[\s\S]){0,6000}?<img\b[^>]*>/i)?.[0]
      ?? previous.match(/^[\s\S]*?<\/h1\s*>/i)?.[0] ?? '';
    const { body, related } = renderArticleLinks(edit.content, edit.internal_links, domain, escape);
    return html.slice(0, tags.lastIndex) + hero + '<div style="white-space:pre-wrap">' + body + '</div>' + related + html.slice(closing.index);
  }

  throw new Error('Article body is missing or unbalanced');
}

function replaceCover(html, image, title, escape) {
  const heading = /<\/h1\s*>/i.exec(html);
  if (!heading) throw new Error('Article heading is missing');
  const offset = heading.index + heading[0].length;
  const after = html.slice(offset);
  const figureImage = /(<figure\b[^>]*>(?:(?!<\/figure>)[\s\S])*?)(<img\b[^>]*>)/i.exec(after);
  const priorityImage = /()(<img\b[^>]*fetchpriority=["']high["'][^>]*>)/i.exec(after);
  const cover = figureImage && (!priorityImage || figureImage.index <= priorityImage.index) ? figureImage : priorityImage;
  if (cover) {
    const start = cover.index + cover[1].length;
    const previous = cover[2].replace(/\s(?:srcset|sizes)\s*=\s*(["'])[^"']*\1/gi, '');
    return html.slice(0, offset + start) + setAttribute(previous, 'src', image, escape) + after.slice(start + cover[2].length);
  }
  const figure = '<figure><img src="' + escape(image) + '" alt="' + escape(title ?? '') + '" style="max-width:100%;height:auto"></figure>';
  return html.slice(0, offset) + figure + after;
}

function editArticle(html, edit, domain, escape) {
  const { title, excerpt, content, meta_title, meta_description, image } = edit;
  if (title !== undefined) {
    const heading = /(<h1\b[^>]*>)[\s\S]*?(<\/h1\s*>)/i;
    if (!heading.test(html)) throw new Error('Article heading is missing');
    html = html.replace(heading, (_, open, close) => open + escape(title) + close);
  }
  if (content !== undefined) html = replaceBody(html, edit, domain, escape);
  if (meta_title !== undefined) html = html.replace(/(<title\b[^>]*>)[\s\S]*?(<\/title\s*>)/i, (_, open, close) => open + escape(meta_title || title) + close);
  if (image !== undefined) html = replaceCover(html, image, title, escape);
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

function editArticleCards(html, edits, escape, site, relative) {
  const tags = /<(article|div|a)\b[^>]*>/gi;
  let opening;
  let offset = 0;
  let result = '';
  while ((opening = tags.exec(html))) {
    const classes = getAttribute(opening[0], 'class')?.split(/\s+/) ?? [];
    if (!classes.some(name => cardClasses.has(name))) continue;
    const closing = endTag(html, opening[1], tags.lastIndex);
    if (!closing) continue;
    const end = closing.index + closing[0].length;
    let card = html.slice(opening.index, end);
    const targets = [...card.matchAll(/\bhref\s*=\s*(["'])(.*?)\1/gi)].map(match => {
      try {
        const url = new URL(match[2], 'https://' + site.domain + '/' + relative);
        if (url.protocol === 'https:' && url.hostname.replace(/^www\./, '') === site.domain) {
          return url.pathname.match(/^\/blog\/([a-z0-9-]+)(?:\.html)?\/?$/i)?.[1];
        }
      } catch { return undefined; }
    }).filter(Boolean);
    const slug = targets.find(target => Object.hasOwn(edits, target));
    if (!slug || new Set(targets).size !== 1) continue;
    const { title, excerpt, image } = edits[slug];
    if (title !== undefined) {
      card = card.replace(/(<h([2-4])\b[^>]*>)([\s\S]*?)(<\/h\2\s*>)/i, (_, open, level, text, close) => {
        const link = text.trim().match(/^(<a\b[^>]*>)[\s\S]*?(<\/a\s*>)$/i);
        const label = link ? link[1] + escape(title) + link[2] : escape(title);
        return open + label + close;
      });
      card = card.replace(/<a\b[^>]*aria-label=["'][^"']*["'][^>]*>/i, tag => setAttribute(tag, 'aria-label', title, escape));
    }
    if (excerpt !== undefined) card = card.replace(/(<p\b[^>]*>)[\s\S]*?(<\/p>)/i, (_, open, close) => open + escape(excerpt) + close);
    if (image !== undefined) card = card.replace(/<img\b[^>]*>/i, tag => setAttribute(tag, 'src', image, escape));
    result += html.slice(offset, opening.index) + card;
    offset = end;
    tags.lastIndex = end;
  }
  return result + html.slice(offset);
}

module.exports = { editArticle, editArticleCards };
