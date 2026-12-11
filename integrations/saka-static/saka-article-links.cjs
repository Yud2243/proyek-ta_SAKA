'use strict';

const internalPath = /^\/(?:blog|produk|paket)\/(?!index(?:\.html)?\/?$)[a-z0-9]+(?:-[a-z0-9]+)*(?:\.html)?\/?$/;
const escapePattern = value => value.replace(/[.*+?^${}()|[\]\\]/g, '\\$&');

function renderArticleLinks(content, entries, domain, escape) {
  const text = String(content ?? '');
  if (!Array.isArray(entries) || entries.length === 0) return { body: escape(text), related: '' };

  const matches = [];
  const links = new Map();
  for (const entry of entries) {
    if (!entry || typeof entry.url !== 'string' || typeof entry.title !== 'string' || !entry.title.trim()) continue;
    let url;
    try { url = new URL(entry.url); } catch { continue; }
    if (url.protocol !== 'https:' || ![domain, `www.${domain}`].includes(url.hostname) || url.port
      || url.username || url.password || url.search || url.hash || !internalPath.test(url.pathname) || links.has(url.pathname)) continue;
    links.set(url.pathname, entry.title);
    if (typeof entry.anchor !== 'string' || !entry.anchor.trim()) continue;
    const pattern = new RegExp(`(?<![\\p{L}\\p{N}])${escapePattern(entry.anchor)}(?![\\p{L}\\p{N}])`, 'iu');
    const match = pattern.exec(text);
    if (match) matches.push({ offset: match.index, value: match[0], path: url.pathname });
  }

  matches.sort((left, right) => left.offset - right.offset || right.value.length - left.value.length);
  const body = [];
  let cursor = 0;
  for (const match of matches) {
    if (match.offset < cursor) continue;
    body.push(escape(text.slice(cursor, match.offset)), `<a href="${escape(match.path)}">${escape(match.value)}</a>`);
    links.delete(match.path);
    cursor = match.offset + match.value.length;
  }
  body.push(escape(text.slice(cursor)));
  const related = links.size > 0 ? `<nav aria-label="Baca juga"><h2>Baca juga</h2><ul>${Array.from(links, ([url, title]) => `<li><a href="${escape(url)}">${escape(title)}</a></li>`).join('')}</ul></nav>` : '';
  return { body: body.join(''), related };
}

module.exports = { renderArticleLinks };
