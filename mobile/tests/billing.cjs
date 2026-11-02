// Pure logic test for the subscription screen: plan order, savings, trials and the required wording. Needs no phone or store.
const assert = require('node:assert/strict');
const { loadTs } = require('./load-ts.cjs');

const { planOptions, trialText, disclosure, manageUrl, formatMoney, TERMS_URL } = loadTs('src/billing.ts');
const plain = (v) => JSON.parse(JSON.stringify(v));
const pkg = (identifier, packageType, price, extra = {}) => ({
  identifier, packageType,
  product: { title: `Ekin ${identifier}`, priceString: `€${price.toFixed(2)}`, price, currencyCode: 'EUR', introPrice: null, ...extra },
});

// Yearly first, then monthly; the yearly plan shows its monthly equivalent and what it saves against twelve monthly payments.
let options = plain(planOptions([pkg('$rc_monthly', 'MONTHLY', 4.99), pkg('$rc_annual', 'ANNUAL', 39.99)]));
assert.deepEqual(options.map((o) => o.kind), ['annual', 'monthly']);
assert.equal(options[0].title, 'Yearly');
assert.equal(options[0].period, 'per year');
assert.equal(options[0].price, '€39.99');
assert.equal(options[0].savings, 'Save 33%');
assert.ok(/3[.,]33/.test(options[0].perMonth), options[0].perMonth);
assert.equal(options[1].savings, null);
assert.equal(options[1].perMonth, null);

// No saving is claimed when there is nothing to compare, when it costs more, or when the currencies differ.
assert.equal(plain(planOptions([pkg('a', 'ANNUAL', 39.99)]))[0].savings, null);
assert.equal(plain(planOptions([pkg('m', 'MONTHLY', 2), pkg('a', 'ANNUAL', 30)]))[0].savings, null);
const usd = pkg('m', 'MONTHLY', 5); usd.product.currencyCode = 'USD';
assert.equal(plain(planOptions([usd, pkg('a', 'ANNUAL', 30)]))[0].savings, null);

// Other packages keep the store's own title and come last; an empty list gives nothing to sell.
options = plain(planOptions([pkg('lifetime', 'LIFETIME', 99), pkg('m', 'MONTHLY', 4.99)]));
assert.deepEqual(options.map((o) => o.kind), ['monthly', 'other']);
assert.equal(options[1].title, 'Ekin lifetime');
assert.deepEqual(plain(planOptions([])), []);

// Trials are only free introductory offers, described from the store's own numbers.
assert.equal(trialText(null), null);
assert.equal(trialText({ price: 0, priceString: '€0.00', cycles: 1, periodUnit: 'DAY', periodNumberOfUnits: 7 }), '7-day free trial');
assert.equal(trialText({ price: 0, priceString: '€0.00', cycles: 1, periodUnit: 'WEEK', periodNumberOfUnits: 1 }), '1-week free trial');
assert.equal(trialText({ price: 0, priceString: '€0.00', cycles: 1, periodUnit: 'WEEK', periodNumberOfUnits: 2 }), '14-day free trial');
assert.equal(trialText({ price: 0, priceString: '€0.00', cycles: 1, periodUnit: 'MONTH', periodNumberOfUnits: 1 }), '1-month free trial');
assert.equal(trialText({ price: 1.99, priceString: '€1.99', cycles: 1, periodUnit: 'MONTH', periodNumberOfUnits: 1 }), null);
const withTrial = plain(planOptions([pkg('a', 'ANNUAL', 39.99, { introPrice: { price: 0, priceString: '€0.00', cycles: 1, periodUnit: 'DAY', periodNumberOfUnits: 7 } })]))[0];
assert.equal(withTrial.trial, '7-day free trial');

// The wording the stores require: price, renewal, how to cancel, and the trial terms.
const text = disclosure('ios', withTrial);
assert.ok(text.includes('€39.99 per year'));
assert.ok(text.includes('24 hours before the end of the current period'));
assert.ok(text.includes('Subscriptions'));
assert.ok(text.startsWith('After the 7-day free trial, you will be charged €39.99 per year.'));
assert.ok(disclosure('android', options[0]).includes('Google Play'));
assert.ok(disclosure('ios').includes('the price shown'));
assert.equal(manageUrl('ios'), 'https://apps.apple.com/account/subscriptions');
assert.ok(manageUrl('android').includes('play.google.com'));
assert.ok(TERMS_URL.startsWith('https://www.apple.com/legal'));
assert.ok(/\d/.test(formatMoney(3.33, 'EUR')));
assert.ok(formatMoney(3.33, 'NOT-A-CURRENCY').includes('3.33'));

console.log('billing tests passed');
