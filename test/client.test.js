// No key and no network: a small made-up API answers on this machine.
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { createServer } from 'node:http';
import { after, before, test } from 'node:test';
import { ApiError, HorseRacingAPI } from '../javascript/index.mjs';

let server, base, api, answers = [], calls = [];
const say = (...list) => { answers = list; calls = []; };

before(async () => {
  server = createServer((req, res) => {
    calls.push({ url: req.url, key: req.headers['x-api-key'] });
    const [status, body, hang] = answers[Math.min(calls.length, answers.length) - 1];
    res.writeHead(status, { 'content-type': 'application/json' });
    if (hang) return res.write('{');
    res.end(typeof body === 'string' ? body : JSON.stringify(body));
  });
  await new Promise(done => server.listen(0, '127.0.0.1', done));
  base = `http://127.0.0.1:${server.address().port}`;
  api = new HorseRacingAPI({ apiKey: 'test-key', baseUrl: base });
});
after(() => { server.closeAllConnections(); server.close(); });

test('the address, the key and the filters', async () => {
  say([200, { data: [], meta: { plan: 'free' } }]);
  const r = await api.resultsYesterday({ region: 'GB', course: null });
  assert.equal(r.meta.plan, 'free');
  assert.deepEqual(calls[0], { url: '/v1/results/yesterday?region=GB', key: 'test-key' });
  await new HorseRacingAPI({ apiKey: 'k', baseUrl: `${base}/v1/` }).countries();
  assert.equal(calls[1].url, '/v1/countries');
});

test('the usual address has the version in it once', async () => {
  const real = globalThis.fetch;
  let asked;
  globalThis.fetch = async url => { asked = String(url); return new Response('{"data":[],"meta":{}}'); };
  try { await new HorseRacingAPI({ apiKey: 'k' }).countries(); } finally { globalThis.fetch = real; }
  assert.equal(asked, 'https://api.apihorseracing.com/v1/countries');
});

test('every method calls the endpoint the README gives, and has its type', async () => {
  const read = f => readFileSync(new URL(`../javascript/${f}`, import.meta.url), 'utf8');
  const rows = [...read('README.md').matchAll(/^\| `(\w+)\(([^)]*)\)` \| `([^`]+)`/gm)], types = read('index.d.ts');
  say([200, { data: [], meta: {} }]);
  for (const [, name, args, path] of rows) {
    await api[name](...args.split(',').slice(1).map(() => 'id/1'));
    assert.equal(calls.at(-1).url, path.replace(/\{\w+\}/, 'id%2F1'), name);
    assert.match(types, new RegExp(`^  ${name}\\(`, 'm'));
  }
  const all = Object.getOwnPropertyNames(HorseRacingAPI.prototype).filter(n => !['constructor', 'pages'].includes(n));
  assert.deepEqual(all.sort(), rows.map(r => r[1]).sort());
  assert.equal(all.length, 64);
});

test('pages', async () => {
  const all = async () => { const out = []; for await (const r of api.pages(p => api.racesSearch(p), { region: 'GB' })) out.push(r); return out; };
  say([200, { data: [1, 2], meta: { next_cursor: 'abc' } }], [200, { data: [3], meta: { next_cursor: null } }]);
  assert.deepEqual(await all(), [1, 2, 3]);
  assert.match(calls[1].url, /cursor=abc/);
  say([200, { data: [1], meta: { next_cursor: 'same' } }]);
  assert.deepEqual(await all(), [1, 1]);
});

test('refusals say why', async () => {
  say([403, { error: { code: 'upgrade_required', message: 'Made-up reason.', request_id: 'req_1' } }]);
  await assert.rejects(api.marketMovers(), e => e instanceof ApiError && e.status === 403 && e.code === 'upgrade_required' && e.requestId === 'req_1' && e.message === 'Made-up reason.');
});

test('anything else is an ApiError too', async () => {
  for (const a of [[502, '<html>'], [200, '<html>'], [200, '[]']]) {
    say(a);
    await assert.rejects(api.countries(), ApiError);
  }
  await assert.rejects(new HorseRacingAPI({ apiKey: 'k', baseUrl: 'http://127.0.0.1:1' }).countries(), /Could not reach/);
  say([200, '', true]);
  await assert.rejects(new HorseRacingAPI({ apiKey: 'k', baseUrl: base, timeout: 200 }).countries(), /timed out/);
  assert.throws(() => new HorseRacingAPI({}), /apiKey/);
});
