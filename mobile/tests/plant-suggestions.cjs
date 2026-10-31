// Exercise the real screen's event handlers without a server or saved account.
const fs = require('node:fs');
const vm = require('node:vm');
const assert = require('node:assert/strict');
const ts = require('typescript');
const slots = []; let cursor = 0;
const calls = []; let response; let chosen;
const React = {
  createElement: (type, props, ...children) => ({ type, props: props || {}, children: children.flat(Infinity) }),
  useState: (initial) => { const id = cursor++; if (!(id in slots)) slots[id] = typeof initial === 'function' ? initial() : initial; return [slots[id], (value) => { slots[id] = typeof value === 'function' ? value(slots[id]) : value; }]; },
  useRef: (initial) => { const id = cursor++; return slots[id] ||= { current: initial }; },
  useEffect: () => {},
};
const source = ts.transpileModule(fs.readFileSync('src/PlantSuggestions.tsx', 'utf8'), { compilerOptions: { module: ts.ModuleKind.CommonJS, jsx: ts.JsxEmit.React, esModuleInterop: true, target: ts.ScriptTarget.ES2022 } }).outputText;
const exportsObject = {};
vm.runInNewContext(source, { exports: exportsObject, require: (name) => {
  if (name === 'react') return React;
  if (name === 'react-native') return { ActivityIndicator: 'Spinner', Pressable: 'Button', Text: 'Text', TextInput: 'Input', View: 'View', StyleSheet: { create: (s) => s } };
  if (name === './api') return { api: async (...args) => { calls.push(args); return await response; } };
  // The photo and summary preview is its own component with its own data; it renders nothing here.
  if (name === './PlantPreview') return { default: () => null };
  throw Error('Unexpected import: ' + name);
}, Intl, Date });
const spaces = [{ id: 7, name: 'Balcony', timezone: 'Europe/Istanbul', kind: 'pot', exposure: 'sun', indoors: false, drainage: true, volume_litres: 40 }];
const props = { spaces, initialSpace: '7', onChoose: (...args) => { chosen = args; }, onCreate: () => {} };
const render = () => { cursor = 0; return exportsObject.default(props); };
const nodes = (tree) => typeof tree === 'object' && tree ? [tree, ...tree.children.flatMap(nodes)] : [];
const text = (tree) => typeof tree === 'object' && tree ? tree.children.map(text).join('') : String(tree ?? '');
const button = (tree, title) => nodes(tree).find((n) => n.type === 'Button' && text(n) === title);
const input = (tree) => nodes(tree).find((n) => n.type === 'Input');
const suggestions = Array.from({ length: 18 }, (_, i) => ({ species: 'crop' + i, label: 'Crop ' + i, difficulty: i < 10 ? 'easy' : i < 15 ? 'moderate' : 'hard', suitability: 'good_fit', difficulty_reason: 'Routine care', planting_method: 'Direct sow', harvest_days: [30, 60], min_volume_litres: 4, light: ['sun'], warnings: [], advice: 'Check moisture.' }));
(async () => {
  let tree = render();
  assert.equal(input(tree).props.value, exportsObject.dateInZone('Europe/Istanbul'));
  input(tree).props.onChangeText('2027-05-01'); tree = render();
  response = { planting_date: '2027-05-01', mode: 'rules', climate: { status: 'unavailable', note: 'Provisional' }, forecast: { status: 'not_applicable' }, warnings: [], suggestions, excluded: [] };
  await button(tree, 'Find plants').props.onPress(); tree = render();
  assert.equal(calls[0][0], '/plant-suggestions');
  assert.equal(calls[0][1].space_id, 7);
  assert.equal(calls[0][1].planting_date, '2027-05-01');
  assert.equal(nodes(tree).filter((n) => n.type === 'Button' && text(n) === 'Choose this plant').length, 9);
  button(tree, 'Show more').props.onPress(); tree = render();
  assert.equal(nodes(tree).filter((n) => n.type === 'Button' && text(n) === 'Choose this plant').length, 18);
  button(tree, 'Choose this plant').props.onPress();
  assert.equal(chosen[0].species, 'crop0'); assert.equal(chosen[1].id, 7); assert.equal(chosen[2], '2027-05-01');
  let resolve; response = new Promise((r) => { resolve = r; });
  const pending = button(tree, 'Find plants').props.onPress();
  tree = render(); input(tree).props.onChangeText('2027-06-01'); render();
  resolve({ suggestions: [] }); await pending; tree = render();
  assert(!text(tree).includes('Crop 0')); assert.equal(input(tree).props.value, '2027-06-01');
  assert(calls.every((call) => call[0] === '/plant-suggestions'));
  console.log('PASS: timezone date, request context, nine-result limit, show more, selection handoff, stale response rejection, no planting side effects');
})().catch((error) => { console.error(error); process.exitCode = 1; });
