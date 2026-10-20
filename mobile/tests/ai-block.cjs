// Pure logic test for the "AI was refused" notifications; needs no server, device or UI.
const assert = require('node:assert/strict');
const { loadTs } = require('./load-ts.cjs');

const { onAiBlock, notifyAiBlock, openPaywall } = loadTs('src/aiBlock.ts');
const seen = [];
const off = onAiBlock((r) => seen.push(r));

notifyAiBlock(null);
notifyAiBlock('nonsense');
notifyAiBlock(undefined);
assert.deepEqual(seen, [], 'only verify and limit are announced');

notifyAiBlock('verify');
notifyAiBlock('limit'); // within a minute: ignored, so busy screens never stack prompts
assert.deepEqual(seen, ['verify']);

openPaywall(); // a button press always shows the paywall
assert.deepEqual(seen, ['verify', 'limit']);

off();
notifyAiBlock('verify', true);
assert.equal(seen.length, 2, 'removed listeners are not called');
console.log('ai block tests passed');
