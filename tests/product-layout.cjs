const { test } = require('node:test');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const ts = require('typescript');
const { JSDOM } = require('jsdom');

const dom = new JSDOM('<!doctype html><body></body>');
global.window = dom.window;
global.document = dom.window.document;
const $ = require('jquery');
window.jQuery = $;
const cache = new Map();
function load(file) {
  file = path.resolve(file);
  if (cache.has(file)) return cache.get(file).exports;
  const module = { exports: {} };
  cache.set(file, module);
  const source = ts.transpileModule(fs.readFileSync(file, 'utf8'), {
    compilerOptions: { module: ts.ModuleKind.CommonJS, target: ts.ScriptTarget.ES2020 },
  }).outputText;
  const localRequire = name => {
    if (name === 'itmar-block-packages') return { displayFormated: String, slideBlockSwiperInit() {} };
    if (name.startsWith('.')) return load(path.resolve(path.dirname(file), name + '.ts'));
    throw Error('Unexpected dependency: ' + name);
  };
  new Function('require', 'module', 'exports', source)(localRequire, module, module.exports);
  return module.exports;
}
const { replaceContent } = load(path.join(__dirname, '../src/replaceContent.ts'));
const product = (width, height, title) => ({ title, media: { edges: [{ node: {
  mediaContentType: 'IMAGE', image: { url: 'fixture.png', width, height },
} }] } });
function fixture() {
  document.body.innerHTML = `<div id="products"><div class="template_unit unit_hide">${[0, 1, 2, 3].map(index =>
    `<form><div class="unit_design_${index}" data-layout="${index}">${index % 2 ? '<figure>image</figure><section>details</section>' : '<section>details</section><figure>image</figure>'}<div class="wp-block-itmar-design-title sp_field_title"><h3>template</h3></div></div></form>`
  ).join('')}</div></div>`;
  return $('#products');
}
const layouts = target => target.children().not('.template_unit').find('[data-layout]').map((_, element) => Number(element.dataset.layout)).get();

test('square product cards alternate their actual content layouts and survive a rerender', () => {
  const target = fixture();
  const products = ['first', 'second', 'third'].map(title => product(1600, 1600, title));
  replaceContent(products, target);
  assert.deepEqual(layouts(target), [0, 1, 0]);
  const cards = target.children().not('.template_unit');
  assert.equal(cards.eq(0).find('[data-layout]').children().first()[0].tagName, 'SECTION');
  assert.equal(cards.eq(1).find('[data-layout]').children().first()[0].tagName, 'FIGURE');
  assert.deepEqual(cards.find('h3').map((_, element) => element.textContent).get(), ['first', 'second', 'third']);
  replaceContent(products, target);
  assert.deepEqual(layouts(target), [0, 1, 0]);
  assert.equal(target.find('.template_unit [data-layout]').length, 4);
});

test('landscape and portrait products retain their respective odd/even templates', () => {
  const target = fixture();
  replaceContent([product(1600, 900, 'wide odd'), product(1600, 900, 'wide even'), product(600, 1200, 'tall odd'), product(600, 1200, 'tall even')], target);
  assert.deepEqual(layouts(target), [0, 1, 2, 3]);
});

test('near-square boundaries and unavailable image sizes also preserve parity', () => {
  for (const size of [[1200, 1000], [800, 1000], [undefined, undefined]]) {
    const target = fixture();
    replaceContent([product(...size, 'odd'), product(...size, 'even')], target);
    assert.deepEqual(layouts(target), [0, 1]);
  }
});
