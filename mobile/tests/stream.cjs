// Pure logic test for server-sent event parsing; needs no server, device or UI.
const assert = require('node:assert/strict');
const { loadTs } = require('./load-ts.cjs');

const { parseSse, appendDelta, plainText } = loadTs('src/stream.ts');
const plain = (value) => JSON.parse(JSON.stringify(value));
const ev = (o) => `data: ${JSON.stringify(o)}\n\n`;

// Whole events, in order.
let r = parseSse(ev({ type: 'delta', text: 'Hello ' }) + ev({ type: 'delta', text: 'world' }));
assert.deepEqual(plain(r.events), [{ type: 'delta', text: 'Hello ' }, { type: 'delta', text: 'world' }]);
assert.equal(r.rest, '');

// A partial event waits for the next chunk, wherever the network split it (even mid-JSON or mid-emoji-free text).
const full = ev({ type: 'delta', text: 'one' }) + ev({ type: 'done', mode: 'ai', answer: 'one' });
for (let cut = 1; cut < full.length; cut++) {
  const a = parseSse(full.slice(0, cut));
  const b = parseSse(a.rest + full.slice(cut));
  assert.deepEqual(plain([...a.events, ...b.events]), [{ type: 'delta', text: 'one' }, { type: 'done', mode: 'ai', answer: 'one' }], `split at ${cut}`);
  assert.equal(b.rest, '');
}

// Windows line endings, comments, malformed and unknown events are tolerated.
r = parseSse(': keep-alive\n\ndata: {not json}\n\ndata: {"nope":1}\n\n' + ev({ type: 'error', message: 'x' }).replace(/\n/g, '\r\n'));
assert.deepEqual(plain(r.events), [{ type: 'error', message: 'x' }]);

// Text with newlines and unicode survives (JSON escapes the newline, so it never breaks an event).
r = parseSse(ev({ type: 'delta', text: 'a\nb — ünï 🌱' }));
assert.equal(r.events[0].text, 'a\nb — ünï 🌱');

// Accumulating deltas; the final event replaces the text on screen, so only deltas append.
let text = '';
for (const e of parseSse(ev({ type: 'delta', text: 'Check ' }) + ev({ type: 'delta', text: 'soil.' }) + ev({ type: 'done', mode: 'ai' })).events) text = appendDelta(text, e);
assert.equal(text, 'Check soil.');

// Markdown markers are removed for display; ordinary hyphens and stars inside sentences are kept.
assert.equal(plainText('**Soil:** check it\n* Light\n- Pests\n## Next\nWell-drained 5*2 pots'), 'Soil: check it\n• Light\n• Pests\nNext\nWell-drained 5*2 pots');

console.log('stream tests passed');
