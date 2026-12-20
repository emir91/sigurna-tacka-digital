import assert from 'node:assert/strict';
import { after, before, test } from 'node:test';
import { createElement } from 'react';
import { renderToStaticMarkup } from 'react-dom/server';
import { MemoryRouter } from 'react-router';
import { createServer } from 'vite';

let server;
let App;
let categories;

const expected = [
  {
    slug: 'centar-za-socijalni-rad',
    title: 'Centar za socijalni rad',
    body: 'Socijalna zaštita, zaštita porodice i djece te usmjeravanje prema dostupnim uslugama.',
    label: 'Kantonalni centar za socijalni rad – službe po općinama',
    url: 'https://kcsr.ba/sluzbe-socijalne-zastite-opcina',
    phones: [],
  },
  {
    slug: 'centar-za-mentalno-zdravlje',
    title: 'Centri za mentalno zdravlje',
    body: 'Psihološka, psihijatrijska i psihosocijalna podrška.',
    label: 'Kontakti centara za mentalno zdravlje u KS',
    url: 'https://udruzenjemenssana.org/info-centar-menssana/kontakt-podaci-nadleznih-sluzbi-za-mentalno-zdravlje-u-kantonu-sarajevo/centri-za-mentalno-zdravlje/',
    phones: [],
  },
  {
    slug: 'policija',
    title: 'Policija',
    body: 'Prijava nasilja, prijetnji i neposredne ugroženosti.',
    label: 'MUP Kantona Sarajevo – kontakti policijskih stanica',
    url: 'https://mup.ks.gov.ba/?qt-kontakti=1&quicktabs_2=0',
    phones: [{ label: 'Hitni broj', number: '122' }],
  },
  {
    slug: 'hitna-pomoc',
    title: 'Hitna medicinska pomoć',
    body: 'Hitno zdravstveno zbrinjavanje u slučaju povreda ili ugroženosti zdravlja.',
    label: 'Zavod za hitnu medicinsku pomoć KS',
    url: 'https://hitnaks.ba/kontakti/',
    phones: [{ label: 'Hitni broj', number: '124' }],
  },
  {
    slug: 'pravna-pomoc',
    title: 'Besplatna pravna pomoć',
    body: 'Informisanje o pravima i mogućnostima ostvarivanja pravne zaštite.',
    label: 'Kantonalni zavod za pružanje besplatne pravne pomoći',
    url: 'https://zbpp.ks.gov.ba/kontakti',
    phones: [],
  },
  {
    slug: 'sigurne-kuce',
    title: 'Sigurne kuće i specijalizirane organizacije',
    body: 'Specijalizirana podrška osobama koje doživljavaju nasilje i mogućnost zbrinjavanja u sigurnu kuću.',
    label: 'Fondacija lokalne demokratije – SOS i podrška',
    url: 'https://fld.ba/bs/servisi/sos',
    phones: [
      { label: 'SOS telefon KS', number: '033 222 000' },
      { label: 'SOS telefon FBiH', number: '1265' },
    ],
  },
];

before(async () => {
  server = await createServer({
    server: { middlewareMode: true },
    appType: 'custom',
    logLevel: 'silent',
  });
  App = (await server.ssrLoadModule('/src/App.tsx')).default;
  categories = (await server.ssrLoadModule('/src/data/supportCategories.ts')).supportCategories;
});

after(async () => {
  await server?.close();
});

const render = (path) =>
  renderToStaticMarkup(createElement(MemoryRouter, { initialEntries: [path] }, createElement(App)));

test('cards preserve order, titles and safe-houses ID while linking to all six detail routes', () => {
  assert.deepEqual(categories.map(({ id }) => id), [
    'centar-za-socijalni-rad',
    'centar-za-mentalno-zdravlje',
    'policija',
    'hitna-pomoc',
    'pravna-pomoc',
    'sigurne-kuce-specijalizirane-organizacije',
  ]);
  const markup = render('/podrska');
  for (const category of categories) {
    assert.ok(markup.includes(`href="/podrska/${category.slug}"`));
    assert.ok(markup.includes(category.title));
  }
});

test('detail pages show supplied content, exact URLs and optional phone text', () => {
  for (const entry of expected) {
    const category = categories.find(({ slug }) => slug === entry.slug);
    assert.equal(category.detailTitle ?? category.title, entry.title);
    assert.equal(category.body, entry.body);
    assert.deepEqual(category.link, { label: entry.label, url: entry.url });
    assert.deepEqual(category.phones ?? [], entry.phones);
    const markup = render(`/podrska/${entry.slug}`);
    assert.equal((markup.match(/<h1\b/g) ?? []).length, 1);
    assert.ok(markup.includes(entry.title));
    assert.ok(markup.includes(entry.body));
    assert.ok(markup.includes(entry.label));
    assert.ok(markup.includes(`href="${entry.url.replaceAll('&', '&amp;')}"`));
    assert.ok(markup.includes('href="/podrska"'));
    for (const phone of entry.phones) {
      assert.ok(markup.includes(`${phone.label}: ${phone.number}`));
    }
    assert.doesNotMatch(markup, /href="tel:/);
    if (entry.phones.length === 0) assert.doesNotMatch(markup, /<ul/);
  }
});

test('old safe-houses ID remains a working alias and unknown slugs show not-found', () => {
  assert.ok(render('/podrska/sigurne-kuce-specijalizirane-organizacije').includes(expected[5].title));
  assert.ok(render('/podrska/nepoznato').includes('Stranica nije pronađena'));
});
