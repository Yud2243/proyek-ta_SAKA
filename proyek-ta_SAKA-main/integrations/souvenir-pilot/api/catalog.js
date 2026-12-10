// Public read-only bridge. The SAKA key exists only in the server environment.
module.exports = async function handler(req, res) {
  res.setHeader('Cache-Control', 'no-store');
  if (req.method !== 'GET') {
    res.setHeader('Allow', 'GET');
    return res.status(405).json({ error: 'Metode tidak didukung.' });
  }

  const type = req.query.type;
  if (type !== 'products' && type !== 'articles') {
    return res.status(400).json({ error: 'Jenis konten tidak valid.' });
  }

  const { SAKA_BASE_URL, SAKA_SITE_SLUG, SAKA_SITE_KEY } = process.env;
  if (!SAKA_BASE_URL || !SAKA_SITE_KEY || !/^[a-z0-9-]+$/.test(SAKA_SITE_SLUG || '')) {
    return res.status(503).json({ error: 'Katalog sementara tidak tersedia.' });
  }

  let base;
  try {
    base = new URL(SAKA_BASE_URL);
    const local = process.env.NODE_ENV !== 'production' &&
      base.protocol === 'http:' && ['localhost', '127.0.0.1'].includes(base.hostname);
    if ((!local && base.protocol !== 'https:') || base.username || base.password || base.search || base.hash) {
      throw new Error('Invalid URL');
    }
  } catch {
    return res.status(503).json({ error: 'Katalog sementara tidak tersedia.' });
  }

  const endpoint = new URL(`${base.pathname.replace(/\/$/, '')}/api/v1/sites/${SAKA_SITE_SLUG}/${type}`, base.origin);
  try {
    const upstream = await fetch(endpoint, {
      headers: { Accept: 'application/json', 'X-Site-Key': SAKA_SITE_KEY },
      signal: AbortSignal.timeout(8000),
      redirect: 'error',
      cache: 'no-store',
    });
    if (!upstream.ok) throw new Error('Upstream request failed');
    const result = await upstream.json();
    if (!Array.isArray(result.data)) throw new Error('Invalid response');
    // Return public content only, never the website credentials or upstream errors.
    return res.status(200).json({ data: result.data });
  } catch {
    return res.status(502).json({ error: 'Katalog sementara tidak tersedia.' });
  }
};
