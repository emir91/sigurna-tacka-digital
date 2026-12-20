import assert from 'node:assert/strict';
import { after, before, test } from 'node:test';
import { createServer } from 'vite';

let server;
let qr;
const originalFetch = globalThis.fetch;
const originalDocument = globalThis.document;
const originalWarn = console.warn;
const token = 'a'.repeat(64);
const endpoint = 'https://example.test/?rest_route=%2Fsigurna-tacka%2Fv1%2Fqr%2Fconfirm&lang=bs';

before(async () => {
  server = await createServer({
    server: { middlewareMode: true },
    appType: 'custom',
    logLevel: 'silent',
  });
  qr = await server.ssrLoadModule('/src/utils/qrVisit.ts');
  globalThis.document = {
    getElementById: () => ({ textContent: JSON.stringify({ qrConfirmUrl: endpoint }) }),
  };
  console.warn = () => {};
});

after(async () => {
  globalThis.fetch = originalFetch;
  globalThis.document = originalDocument;
  console.warn = originalWarn;
  await server?.close();
});

test('no token leaves the URL unchanged and makes no request', async () => {
  let replaced = false;
  const history = { state: { index: 2 }, replaceState: () => { replaced = true; } };
  const captured = qr.captureQrToken(
    { pathname: '/app/', search: '?lang=bs', hash: '#/moduli?std_qr_token=not-a-query-token' },
    history,
  );
  assert.equal(captured, null);
  globalThis.fetch = () => { throw new Error('Unexpected request'); };
  await qr.createQrConfirmation(captured)();
  assert.equal(replaced, false);
});

test('captures and removes only QR parameters while preserving state and the raw query and hash', () => {
  const state = { index: 7, custom: { value: 'kept' } };
  let replacement;
  const captured = qr.captureQrToken(
    {
      pathname: '/subdir/app/',
      search: `?lang=bs&x=one%20two&?std_qr_token=keep&%73td_qr_token=${token}&x=a%2Bb&std_qr_token=other`,
      hash: '#/moduli/licne-granice?tab=1',
    },
    { state, replaceState: (...args) => { replacement = args; } },
  );
  assert.equal(captured, token);
  assert.equal(replacement[0], state);
  assert.equal(replacement[1], '');
  assert.equal(replacement[2], '/subdir/app/?lang=bs&x=one%20two&?std_qr_token=keep&x=a%2Bb#/moduli/licne-granice?tab=1');

  qr.captureQrToken(
    { pathname: '/app/', search: `?std_qr_token=${token}`, hash: '#/podrska' },
    { state: null, replaceState: (...args) => { replacement = args; } },
  );
  assert.equal(replacement[2], '/app/#/podrska');
});

test('posts the configured endpoint and JSON payload once despite repeated mount effects', async () => {
  let calls = 0;
  let finish;
  globalThis.fetch = (url, options) => {
    calls++;
    assert.equal(url, endpoint);
    assert.equal(options.method, 'POST');
    assert.equal(options.credentials, 'omit');
    assert.equal(options.cache, 'no-store');
    assert.equal(options.headers['Content-Type'], 'application/json');
    assert.deepEqual(JSON.parse(options.body), { token });
    return new Promise((resolve) => { finish = resolve; });
  };
  const confirm = qr.createQrConfirmation(token);
  const first = confirm();
  await confirm();
  assert.equal(calls, 1);
  finish(Response.json({ success: true }));
  await first;
  await confirm();
  assert.equal(calls, 1);
});

test('retries network and server failures once with the same token', async () => {
  for (const failure of ['network', 'server']) {
    const bodies = [];
    globalThis.fetch = async (_url, options) => {
      bodies.push(options.body);
      if (bodies.length === 1) {
        if (failure === 'network') throw new TypeError('Network error');
        return new Response('', { status: 503 });
      }
      return Response.json({ success: true });
    };
    await qr.createQrConfirmation(token)();
    assert.equal(bodies.length, 2);
    assert.equal(bodies[0], bodies[1]);
  }
  let calls = 0;
  globalThis.fetch = async () => {
    calls++;
    return new Response('', { status: 500 });
  };
  const confirm = qr.createQrConfirmation(token);
  await confirm();
  await confirm();
  assert.equal(calls, 2);
});

test('does not retry invalid or expired tokens, client errors or malformed success responses', async () => {
  for (const response of [
    new Response('', { status: 400 }),
    new Response('', { status: 404 }),
    new Response('', { status: 429 }),
    Response.json({ success: false }),
    new Response('not json', { status: 200 }),
  ]) {
    let calls = 0;
    globalThis.fetch = async () => { calls++; return response; };
    await qr.createQrConfirmation(token)();
    assert.equal(calls, 1);
  }
  let calls = 0;
  globalThis.fetch = async () => { calls++; return Response.json({ success: true }); };
  await qr.createQrConfirmation('invalid')();
  assert.equal(calls, 0);
});

test('missing configuration and URL cleanup failures do not reject or send a request', async () => {
  globalThis.document = { getElementById: () => null };
  globalThis.fetch = () => { throw new Error('Unexpected request'); };
  await qr.createQrConfirmation(token)();
  const captured = qr.captureQrToken(
    { pathname: '/app/', search: `?std_qr_token=${token}`, hash: '#/' },
    { state: null, replaceState: () => { throw new DOMException('Denied', 'SecurityError'); } },
  );
  assert.equal(captured, null);
  globalThis.document = {
    getElementById: () => ({ textContent: JSON.stringify({ qrConfirmUrl: endpoint }) }),
  };
});
