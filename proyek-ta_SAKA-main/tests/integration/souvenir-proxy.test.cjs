const test = require('node:test');
const assert = require('node:assert/strict');
const handler = require('../../../integrations/souvenir-pilot/api/catalog.js');

function response() {
  return {
    headers: {},
    setHeader(name, value) { this.headers[name] = value; },
    status(value) { this.statusCode = value; return this; },
    json(value) { this.body = value; return this; },
  };
}

test('bridge sends the secret only to the configured backend and returns content', async () => {
  const oldFetch = global.fetch;
  process.env.SAKA_BASE_URL = 'https://hub.example.test';
  process.env.SAKA_SITE_SLUG = 'souvenir-pernikahan';
  process.env.SAKA_SITE_KEY = 'private-key';
  global.fetch = async (url, options) => {
    assert.equal(url.href, 'https://hub.example.test/api/v1/sites/souvenir-pernikahan/products');
    assert.equal(options.headers['X-Site-Key'], 'private-key');
    return { ok: true, json: async () => ({ website: { api_key: 'private-key' }, data: [{ name: 'Produk' }] }) };
  };
  try {
    const res = response();
    await handler({ method: 'GET', query: { type: 'products' } }, res);
    assert.equal(res.statusCode, 200);
    assert.deepEqual(res.body, { data: [{ name: 'Produk' }] });
    assert.equal(res.headers['Cache-Control'], 'no-store');
  } finally { global.fetch = oldFetch; }
});

test('bridge rejects unsupported methods, types and unsafe backend URLs', async () => {
  let res = response();
  await handler({ method: 'POST', query: { type: 'products' } }, res);
  assert.equal(res.statusCode, 405);
  res = response();
  await handler({ method: 'GET', query: { type: '../users' } }, res);
  assert.equal(res.statusCode, 400);
  process.env.SAKA_BASE_URL = 'http://untrusted.example';
  res = response();
  await handler({ method: 'GET', query: { type: 'articles' } }, res);
  assert.equal(res.statusCode, 503);
});

test('upstream failures do not expose credentials', async () => {
  const oldFetch = global.fetch;
  process.env.SAKA_BASE_URL = 'https://hub.example.test';
  global.fetch = async () => { throw new Error('secret private-key'); };
  try {
    const res = response();
    await handler({ method: 'GET', query: { type: 'articles' } }, res);
    assert.equal(res.statusCode, 502);
    assert.doesNotMatch(JSON.stringify(res.body), /private-key/);
  } finally { global.fetch = oldFetch; }
});
