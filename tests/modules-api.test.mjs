import assert from 'node:assert/strict';
import { after, before, test } from 'node:test';
import { createServer } from 'vite';
import { createElement } from 'react';
import { renderToStaticMarkup } from 'react-dom/server';
import { MemoryRouter, Navigate } from 'react-router';
import { readFileSync } from 'node:fs';
import { runInNewContext } from 'node:vm';

let server;
let config;
let api;
let icons;
let position;
let VideoPlayer;
let WorkbookLink;
let ModuleCard;
let ModuleDetailView;
const originalFetch = globalThis.fetch;
const originalDocument = globalThis.document;

const item = (id = 42, order = 3) => ({
  id,
  slug: 'licne-granice',
  title: 'Lične granice',
  description: '',
  videoUrl: '',
  videoSource: 'youtube',
  videoMimeType: '',
  iconKey: 'shield',
  order,
});
const urls = {
  modulesUrl: 'https://example.test/wp-json/sigurna-tacka/v1/modules',
  moduleUrlTemplate:
    'https://example.test/wp-json/sigurna-tacka/v1/modules/__STD_MODULE_SLUG__',
};

before(async () => {
  server = await createServer({
    envFile: false,
    server: { middlewareMode: true },
    appType: 'custom',
    logLevel: 'silent',
  });
  config = await server.ssrLoadModule('/src/utils/apiConfig.ts');
  api = await server.ssrLoadModule('/src/utils/modulesApi.ts');
  icons = await server.ssrLoadModule('/src/utils/moduleIcons.ts');
  position = await server.ssrLoadModule('/src/utils/modulePosition.ts');
  VideoPlayer = (await server.ssrLoadModule('/src/components/VideoPlayer/VideoPlayer.tsx')).default;
  ({ WorkbookLink, ModuleDetailView } = await server.ssrLoadModule('/src/pages/ModulePage/ModulePage.tsx'));
  ModuleCard = (await server.ssrLoadModule('/src/components/ModuleCard/ModuleCard.tsx')).default;
  globalThis.document = {
    getElementById: () => ({ textContent: JSON.stringify(urls) }),
  };
});

after(async () => {
  globalThis.fetch = originalFetch;
  globalThis.document = originalDocument;
  await server?.close();
});

test('endpoint templates preserve pretty and rest_route URLs and query parameters', () => {
  assert.equal(
    config.moduleDetailUrl(config.parseApiConfig(urls), 'lične & granice'),
    'https://example.test/wp-json/sigurna-tacka/v1/modules/li%C4%8Dne%20%26%20granice',
  );
  const plain = config.parseApiConfig({
    modulesUrl:
      'https://example.test/?rest_route=/sigurna-tacka/v1/modules&lang=bs',
    moduleUrlTemplate:
      'https://example.test/?rest_route=/sigurna-tacka/v1/modules/__STD_MODULE_SLUG__&lang=bs',
  });
  assert.equal(
    config.moduleDetailUrl(plain, 'x y'),
    'https://example.test/?rest_route=/sigurna-tacka/v1/modules/x%20y&lang=bs',
  );
  assert.throws(() =>
    config.parseApiConfig({ ...urls, moduleUrlTemplate: urls.modulesUrl }),
  );
  assert.throws(() =>
    config.parseApiConfig({ ...urls, modulesUrl: 'https://u:p@example.test/' }),
  );
});

test('collection success, empty, HTTP error and malformed response', async () => {
  const signal = new AbortController().signal;
  globalThis.fetch = async (url, options) => {
    assert.equal(url, urls.modulesUrl);
    assert.equal(options.cache, 'no-store');
    assert.equal(options.credentials, 'omit');
    assert.equal(options.signal, signal);
    return Response.json({ items: [item()], total: 1 });
  };
  assert.deepEqual(await api.getModules(signal), { items: [{ ...item(), moduleType: 'educational' }], total: 1 });
  globalThis.fetch = async () => Response.json({ items: [], total: 0 });
  assert.deepEqual(await api.getModules(signal), { items: [], total: 0 });
  globalThis.fetch = async () => new Response('', { status: 500 });
  await assert.rejects(api.getModules(signal), { kind: 'request' });
  globalThis.fetch = async () =>
    Response.json({ items: [{ ...item(), id: '42' }], total: 1 });
  await assert.rejects(api.getModules(signal), { kind: 'invalid' });
  globalThis.fetch = async () => new Response('not json', { status: 200 });
  await assert.rejects(api.getModules(signal), { kind: 'invalid' });
  globalThis.fetch = async () => {
    throw new TypeError('Network failure');
  };
  await assert.rejects(api.getModules(signal), { name: 'TypeError' });
  globalThis.document = { getElementById: () => null };
  await assert.rejects(api.getModules(signal), /Missing API configuration/);
  globalThis.document = {
    getElementById: () => ({ textContent: JSON.stringify(urls) }),
  };
});

test('detail success, genuine 404, missing endpoint, and server failure', async () => {
  const signal = new AbortController().signal;
  globalThis.fetch = async (url) => {
    assert.equal(
      url,
      urls.moduleUrlTemplate.replace('__STD_MODULE_SLUG__', 'licne-granice'),
    );
    return Response.json(item());
  };
  assert.deepEqual(await api.getModuleBySlug('licne-granice', signal), { ...item(), moduleType: 'educational' });
  globalThis.fetch = async () =>
    Response.json({ code: 'std_module_not_found' }, { status: 404 });
  await assert.rejects(api.getModuleBySlug('missing', signal), {
    kind: 'not-found',
  });
  globalThis.fetch = async () =>
    Response.json({ code: 'rest_no_route' }, { status: 404 });
  await assert.rejects(api.getModuleBySlug('missing', signal), {
    kind: 'request',
  });
  globalThis.fetch = async () => new Response('', { status: 503 });
  await assert.rejects(api.getModuleBySlug('missing', signal), {
    kind: 'request',
  });
  globalThis.fetch = async () => Response.json({ ...item(), order: null });
  await assert.rejects(api.getModuleBySlug('missing', signal), {
    kind: 'invalid',
  });
});

test('unknown icon uses local fallback and positions use list index, not database order', () => {
  assert.equal(icons.getModuleIcon('unknown'), icons.getModuleIcon('eye'));
  assert.equal(icons.getModuleIcon('__proto__'), icons.getModuleIcon('eye'));
  assert.deepEqual(position.getModulePosition([item(81, 3)], 81), {
    position: 1,
    total: 1,
  });
  assert.deepEqual(position.getModulePosition([item(81, 3), item(7, 42)], 7), {
    position: 2,
    total: 2,
  });
  assert.equal(position.getModulePosition([item()], 7), null);
});

test('module types support old responses, card destinations and educational progress', async () => {
  const educational = { ...item(1), slug: 'podrska', title: 'Gdje potražiti podršku', moduleType: 'educational' };
  const support = { ...item(2), slug: 'podrska', title: 'Gdje potražiti podršku', moduleType: 'support' };
  const legacy = { ...item(3), slug: 'last' };
  for (const module of [educational, support, legacy]) assert.equal(api.isModule(module), true);
  for (const moduleType of ['other', null, undefined, 1]) assert.equal(api.isModule({ ...item(), moduleType }), false);
  globalThis.fetch = async () => Response.json({ items: [educational, support, legacy], total: 3 });
  const { items } = await api.getModules(new AbortController().signal);
  assert.deepEqual(items.map((module) => module.moduleType), ['educational', 'support', 'educational']);

  const card = (module) => renderToStaticMarkup(createElement(
    MemoryRouter, null, createElement(ModuleCard, { module, number: 1 }),
  ));
  assert.match(card(items[1]), /href="\/podrska"/);
  assert.match(card(items[0]), /href="\/moduli\/podrska"/);
  assert.match(card(items[2]), /href="\/moduli\/last"/);
  assert.deepEqual(position.getModulePosition([items[1], items[0], items[1], items[2]], 3), { position: 2, total: 2 });
  assert.equal(position.getModulePosition(items, 2), null);

  globalThis.fetch = async () => Response.json({ items: [{ ...support, moduleType: null }], total: 1 });
  await assert.rejects(api.getModules(new AbortController().signal), { kind: 'invalid' });
  globalThis.fetch = async () => Response.json({ ...support, moduleType: 'invalid' });
  await assert.rejects(api.getModuleBySlug('podrska', new AbortController().signal), { kind: 'invalid' });
});

test('resolved support detail redirects with history replacement; other states remain visible', async () => {
  const props = { slug: 'podrska', collection: null, onRetry: () => {} };
  globalThis.fetch = async () => Response.json({
    ...item(), slug: 'podrska', title: 'Gdje potražiti podršku', moduleType: 'support',
  });
  const module = await api.getModuleBySlug('podrska', new AbortController().signal);
  assert.equal(module.moduleType, 'support');
  const redirect = ModuleDetailView({ ...props, detail: { status: 'success', module } });
  assert.equal(redirect.type, Navigate);
  assert.equal(redirect.props.to, '/podrska');
  assert.equal(redirect.props.replace, true);

  const view = (detail, collection = null) => renderToStaticMarkup(createElement(
    MemoryRouter, null, createElement(ModuleDetailView, { ...props, detail, collection }),
  ));
  assert.match(view({ status: 'loading' }), /Učitavanje modula/);
  assert.match(view({ status: 'error' }), /Trenutno nije moguće učitati modul/);
  assert.match(view({ status: 'not-found' }), /Modul nije pronađen/);
  const educational = item(1);
  assert.match(view({ status: 'success', module: educational }, [{ ...item(2), moduleType: 'support' }, educational]), /Modul 1 od 1/);
});

test('module type selector hides and disables educational controls without clearing them', () => {
  const type = { value: 'support', handlers: {}, addEventListener(event, handler) { this.handlers[event] = handler; } };
  const fields = { hidden: false, disabled: false };
  const video = { value: '21' };
  const pdf = { value: '24' };
  const elements = {
    'std-module-type': type, 'std-educational-fields': fields,
    'std-video-attachment': video, 'std-pdf-attachment': pdf,
  };
  runInNewContext(
    readFileSync(new URL('../wordpress/sigurna-tacka-digital/assets/module-media.js', import.meta.url), 'utf8'),
    { document: { getElementById: (id) => elements[id] ?? null } },
  );
  assert.equal(fields.hidden, true);
  assert.equal(fields.disabled, true);
  type.value = 'educational';
  type.handlers.change();
  assert.equal(fields.hidden, false);
  assert.equal(fields.disabled, false);
  type.value = 'support';
  type.handlers.change();
  assert.equal(fields.hidden, true);
  assert.equal(fields.disabled, true);
  type.value = 'educational';
  type.handlers.change();
  assert.equal(fields.hidden, false);
  assert.equal(fields.disabled, false);
  assert.equal(video.value, '21');
  assert.equal(pdf.value, '24');
});

test('validates media response fields and renders the selected player', () => {
  const media = { ...item(), videoSource: 'media', videoUrl: 'https://example.test/video.mp4', videoMimeType: 'video/mp4' };
  assert.equal(api.isModule(media), true);
  assert.equal(api.isModule({ ...media, videoUrl: '', videoMimeType: '' }), true);
  assert.equal(api.isModule({ ...media, videoMimeType: 'image/png' }), false);
  assert.equal(api.isModule({ ...media, videoUrl: 'javascript:alert(1)' }), false);
  assert.equal(api.isModule({ ...media, videoSource: 'unknown' }), false);
  assert.equal(api.isModule({ ...media, videoSource: 'none' }), false);
  const props = { title: media.title, videoSource: media.videoSource, videoUrl: media.videoUrl, videoMimeType: media.videoMimeType };
  const markup = renderToStaticMarkup(createElement(VideoPlayer, props));
  assert.match(markup, /<video/);
  assert.match(markup, /controls=""/);
  assert.match(markup, /playsInline=""/i);
  assert.match(markup, /preload="metadata"/);
  assert.match(markup, /type="video\/mp4"/);
  assert.doesNotMatch(markup, /autoplay/i);
  const youtube = { ...props, videoSource: 'youtube', videoMimeType: '', videoUrl: 'https://youtu.be/abcDEF12_-3' };
  const youtubeMarkup = renderToStaticMarkup(createElement(VideoPlayer, youtube));
  assert.match(youtubeMarkup, /Pokreni video/);
  assert.doesNotMatch(youtubeMarkup, /<iframe|youtube-nocookie/);
  assert.match(renderToStaticMarkup(createElement(VideoPlayer, { ...props, videoUrl: '', videoMimeType: '' })), /Video će uskoro biti dostupan/);
  assert.notEqual(VideoPlayer(props).key, VideoPlayer(youtube).key);
  assert.notEqual(VideoPlayer(props).key, VideoPlayer({ ...props, videoUrl: 'https://example.test/other.mp4' }).key);
});

test('validates optional PDF fields and renders only available workbook downloads', () => {
  const workbook = { url: 'https://example.test/uploads/workbook.pdf', filename: 'workbook.pdf' };
  assert.equal(api.isModule(item()), true);
  assert.equal(api.isModule({ ...item(), workbook: null }), true);
  assert.equal(api.isModule({ ...item(), workbook }), true);
  for (const invalid of [
    { ...workbook, url: 'javascript:alert(1)' },
    { ...workbook, url: 'https://user:pass@example.test/book.pdf' },
    { ...workbook, filename: '' },
    { url: workbook.url },
    'https://example.test/book.pdf',
  ]) {
    assert.equal(api.isModule({ ...item(), workbook: invalid }), false);
  }
  assert.equal(renderToStaticMarkup(createElement(WorkbookLink, { module: item() })), '');
  assert.equal(renderToStaticMarkup(createElement(WorkbookLink, { module: { ...item(), workbook: null } })), '');
  const markup = renderToStaticMarkup(createElement(WorkbookLink, { module: { ...item(), workbook } }));
  assert.match(markup, /href="https:\/\/example\.test\/uploads\/workbook\.pdf"/);
  assert.match(markup, /download="workbook\.pdf"/);
  assert.match(markup, /Preuzmi radnu svesku Lične granice/);
});

test('PDF media picker works independently of the video controls', () => {
  const elements = Object.fromEntries(
    ['std-pdf-attachment', 'std-pdf-filename', 'std-select-pdf', 'std-remove-pdf'].map((id) => [
      id,
      { value: '', textContent: '', handlers: {}, addEventListener(event, handler) { this.handlers[event] = handler; } },
    ]),
  );
  let pickerOptions;
  const picker = {
    on(event, handler) { assert.equal(event, 'select'); this.onSelect = handler; },
    open() { this.onSelect(); },
    state() { return { get() { return { first() { return { toJSON() { return { id: 24, filename: 'workbook.pdf' }; } }; } }; } }; },
  };
  runInNewContext(
    readFileSync(new URL('../wordpress/sigurna-tacka-digital/assets/module-media.js', import.meta.url), 'utf8'),
    { document: { getElementById: (id) => elements[id] ?? null }, wp: { media: (options) => { pickerOptions = options; return picker; } } },
  );
  elements['std-select-pdf'].handlers.click();
  assert.equal(pickerOptions.library.type, 'application/pdf');
  assert.equal(elements['std-pdf-attachment'].value, '24');
  assert.equal(elements['std-pdf-filename'].textContent, 'workbook.pdf');
  elements['std-remove-pdf'].handlers.click();
  assert.equal(elements['std-pdf-attachment'].value, '');
});

test('request passes through cancellation instead of reporting an API error', async () => {
  const controller = new AbortController();
  globalThis.fetch = (_url, { signal }) =>
    new Promise((_resolve, reject) => {
      signal.addEventListener('abort', () =>
        reject(new DOMException('Aborted', 'AbortError')),
      );
    });
  const result = api.getModuleBySlug('licne-granice', controller.signal);
  controller.abort();
  await assert.rejects(result, { name: 'AbortError' });
});
