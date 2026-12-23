const { test } = require('node:test');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');
const ts = require('typescript');
const { JSDOM } = require('jsdom');

const dom = new JSDOM('<!doctype html><html lang="ja"><body></body></html>', { url: 'https://fixture.test/' });
global.window = dom.window;
global.document = dom.window.document;
global.localStorage = dom.window.localStorage;
const $ = require('jquery');
window.jQuery = $;
const cache = new Map();
// Keep WordPress/editor dependencies out of these DOM fixtures. Non-money values
// deliberately use the previous formatter, so tests catch currency being discarded.
function legacy(value, format) {
  return format === 'num_amount'
    ? new Intl.NumberFormat('ja-JP', { style: 'currency', currency: 'JPY' }).format(Number(value))
    : String(value);
}
function load(file) {
  file = path.resolve(file);
  if (cache.has(file)) return cache.get(file).exports;
  const module = { exports: {} };
  cache.set(file, module);
  const compiled = ts.transpileModule(fs.readFileSync(file, 'utf8'), {
    compilerOptions: { module: ts.ModuleKind.CommonJS, target: ts.ScriptTarget.ES2020 },
  }).outputText;
  const requireLocal = name => {
    if (name === '@wordpress/i18n') return { __: text => text };
    if (name === 'itmar-block-packages' || name === 'itmar-block-packages/front') return { displayFormated: legacy, slideBlockSwiperInit() {}, sendRegistrationRequest() { throw Error('Network calls are forbidden in currency fixtures'); } };
    if (name.startsWith('.')) return load(path.resolve(path.dirname(file), name + '.ts'));
    return require(name);
  };
  const exposeCartUi = file.endsWith(path.join('cart-block', 'view.ts')) ? '\nexports.testUpdateCartUi = updateCartUi;' : '';
  vm.runInThisContext('(function(require,module,exports,window,document){' + compiled + exposeCartUi + '\n})', { filename: file })(requireLocal, module, module.exports, window, document);
  return module.exports;
}
const root = path.resolve(__dirname, '../src');
const { formatShopifyMoney, cartMoneyValues } = load(path.join(root, 'money.ts'));
const { textEmbed } = load(path.join(root, 'front-common.ts'));
const { replaceContent } = load(path.join(root, 'replaceContent.ts'));
const { testUpdateCartUi } = load(path.join(root, 'blocks/cart-block/view.ts'));
const compact = text => text.replace(/\s+/g, ' ').trim();

test('USD, JPY and three-decimal currencies keep their own precision', () => {
  assert.equal(compact(formatShopifyMoney({ amount: '749.95', currencyCode: 'USD' }, 'ja-JP')), 'USD 749.95');
  assert.equal(compact(formatShopifyMoney({ amount: '749.95', currencyCode: 'JPY' }, 'ja-JP')), 'JPY 750');
  assert.equal(compact(formatShopifyMoney({ amount: '1.234', currencyCode: 'KWD' }, 'en-US')), 'KWD 1.234');
  assert.equal(compact(formatShopifyMoney({ amount: 0, currencyCode: 'USD' })), 'USD 0.00');
  assert.equal(formatShopifyMoney({ amount: '749.95' }), '749.95');
  assert.equal(formatShopifyMoney({ amount: '', currencyCode: 'USD' }), '');
  assert.equal(formatShopifyMoney({ amount: 'bad', currencyCode: 'USD' }), '');
  assert.equal(formatShopifyMoney(50), null);
});

test('product and cart-line templates display MoneyV2, including zero and absent compare-at price', () => {
  const unit = $('<div><div class="template_unit unit_hide"><div class="itmar-wrap"><div class="unit_design_0"><div class="sp_field_title wp-block-itmar-design-title"><h3>title</h3></div><div class="sp_field_price wp-block-itmar-design-title" data-user_format="num_amount" data-decimal="0"><h4>old</h4></div><p class="sp_field_compareAtPrice">old</p><div class="sp_field_quantityAvailable wp-block-itmar-design-title"><h4>old</h4></div></div></div></div></div>');
  replaceContent([{ title: 'Test', variants: { edges: [{ node: {
    price: { amount: '749.95', currencyCode: 'USD' },
    compareAtPrice: { amount: 0, currencyCode: 'USD' }, quantityAvailable: 50,
  } }] } }], unit);
  let rendered = unit.children().not('.template_unit');
  assert.equal(compact(rendered.find('.sp_field_price h4').text()), 'USD 749.95');
  assert.equal(compact(rendered.find('.sp_field_compareAtPrice').text()), 'USD 0.00');
  assert.equal(rendered.find('.sp_field_quantityAvailable h4').text(), '50');
  // Cart normalization places money on the product itself, rather than variants.
  replaceContent([{ title: 'Cart line', price: { amount: 0, currencyCode: 'JPY' }, compareAtPrice: null }], unit);
  rendered = unit.children().not('.template_unit');
  assert.equal(compact(rendered.find('.sp_field_price h4').text()), 'JPY 0');
  assert.equal(rendered.find('.sp_field_compareAtPrice').text(), '');
});

test('cart totals share currency, reset empty carts and preserve quantity formatting', () => {
  const totals = cartMoneyValues({ subtotalAmount: { amount: '1499.90', currencyCode: 'USD' }, totalAmount: { amount: '1509.95', currencyCode: 'USD' }, totalTaxAmount: null }, true);
  const title = $('<div data-user_format="num_amount" data-decimal="0"><h3>old</h3></div>');
  textEmbed(totals.subtotal, title);
  assert.equal(compact(title.text()), 'USD 1,499.90');
  textEmbed(totals.total, title);
  assert.equal(compact(title.text()), 'USD 1,509.95');
  textEmbed(totals.tax, title);
  assert.equal(compact(title.text()), 'USD 0.00');
  textEmbed(cartMoneyValues(null, false, totals.currencyCode).total, title);
  assert.equal(compact(title.text()), 'USD 0.00');
  textEmbed(cartMoneyValues(null, false).total, title);
  assert.equal(title.text(), '0');
  const quantity = $('<div><h3>old</h3></div>');
  textEmbed(3, quantity);
  assert.equal(quantity.text(), '3');
});

test('the actual cart UI passes money to subtotal, tax and total headings', () => {
  document.body.innerHTML = '<div class="wp-block-itmar-design-title" data-unique_id="cart-test"><h3>0</h3><button class="modal_open_btn" data-modal_id="cart-modal"></button></div><div id="cart-modal"><div class="wp-block-itmar-cart-block"></div><div data-unique_id="subtotalAmount" data-user_format="num_amount"><h3>old</h3></div><div data-unique_id="totalTaxAmount" data-user_format="num_amount"><h3>old</h3></div><div data-unique_id="totalAmount" data-user_format="num_amount"><h3>old</h3></div></div>';
  const params = { cart_icon_id: 'cart-test', wp_user_id: '', rawCartId: '', cartContents: [{ title: 'Fixture' }], itemCount: 2, estimatedCost: { subtotalAmount: { amount: '1499.90', currencyCode: 'USD' }, totalTaxAmount: { amount: '10.05', currencyCode: 'USD' }, totalAmount: { amount: '1509.95', currencyCode: 'USD' } } };
  testUpdateCartUi(params);
  const text = key => compact($(`[data-unique_id="${key}"] h3`).text());
  assert.equal(text('subtotalAmount'), 'USD 1,499.90');
  assert.equal(text('totalTaxAmount'), 'USD 10.05');
  assert.equal(text('totalAmount'), 'USD 1,509.95');
  testUpdateCartUi({ ...params, cartContents: [], itemCount: 0, estimatedCost: null });
  assert.equal(text('totalAmount'), 'USD 0.00');
  assert.equal(text('cart-test'), '0');
  testUpdateCartUi({ ...params, estimatedCost: { totalAmount: { amount: '5000', currencyCode: 'JPY' } } });
  assert.equal(text('totalAmount'), 'JPY 5,000');
});
